<?php
namespace Abcwww\Imageimport\Quality;

use Bitrix\Main\FileTable;
use Bitrix\Main\IO\File;

/**
 * Конвейер качества: метрики -> decide() -> зона -> действие. Единственное место бизнес-логики.
 *
 * Зоны:
 *  - ok:        без обработки, запись в журнал;
 *  - fix_local: GD-коррекция только по проблемным метрикам, после каждой операции контрольный
 *               детект — без улучшения шаг откатывается;
 *  - enhance:   провайдер улучшения (GenAPI), повторный детект с контролем «стало лучше»,
 *               иначе enhance_failed и файл не трогается; оригинал сохраняется для отката;
 *  - rejected:  без обработки, запись в журнал (решение — за вызывающим кодом).
 *
 * Повторный прогон пропускает уже улучшенные файлы (маркер в DESCRIPTION файла b_file).
 * dry-проверка (dry=true) только фиксирует вердикт в журнале.
 */
final class Processor
{
	/** Маркер в DESCRIPTION файла b_file: картинка уже прошла улучшение. */
	public const MARKER = '[enhanced:abcwww.imageimport v1]';

	public const METHOD_NONE = 'none';
	public const METHOD_FIX_LOCAL = 'fix_local';
	public const METHOD_ENHANCE = 'enhance';
	public const METHOD_SKIP = 'skip';

	private Detector $detector;
	private QualityThresholds $thresholds;
	private EnhanceProviderInterface $enhancer;
	/** Абсолютный каталог хранения оригиналов (создаётся при первом сохранении). */
	private string $originalsDir;
	private int $jpegQuality;

	/** Минимальное улучшение метрики, ниже которого шаг считается бесполезным и откатывается. */
	private const EPS_SHARPNESS = 1.0;
	private const EPS_NOISE = 0.1;
	private const EPS_CLIPPED = 0.001;
	private const EPS_CONTRAST = 0.5;

	public function __construct(
		Detector $detector,
		QualityThresholds $thresholds,
		EnhanceProviderInterface $enhancer,
		string $originalsDirAbsolute,
		int $jpegQuality = 92
	) {
		$this->detector = $detector;
		$this->thresholds = $thresholds;
		$this->enhancer = $enhancer;
		$this->originalsDir = rtrim(str_replace('\\', '/', $originalsDirAbsolute), '/');
		$this->jpegQuality = min(100, max(40, $jpegQuality));
	}

	/**
	 * Обрабатывает одну картинку и пишет запись в журнал качества.
	 * @param int|string $image путь к файлу или CFile-ID
	 * @param string $source import|upload|rework (см. LogTable::SOURCE_*)
	 * @param int $elementId ID элемента инфоблока (для журнала)
	 * @param bool $dry true — только вердикт в журнал, файл не меняется
	 */
	public function process(int|string $image, string $source, int $elementId = 0, bool $dry = false): ProcessorResult
	{
		$result = new ProcessorResult();
		$log = [
			'FILE_ID' => 0,
			'ELEMENT_ID' => $elementId,
			'SOURCE' => $source,
			'DRY' => $dry ? 'Y' : 'N',
		];

		try {
			[$path, $fileId] = $this->resolvePath($image);
			$result->path = $path;
			$result->fileId = $fileId;
			$log['FILE_ID'] = $fileId;

			$metricsBefore = $this->detector->analyze($path);
			$verdict = $this->detector->decide($metricsBefore, $this->thresholds);
			$result->verdictBefore = $verdict->toArray();
			$result->metricsBefore = $metricsBefore->toArray();
			$log['VERDICT'] = $verdict->zone;
			$log['METRICS_BEFORE'] = (string)json_encode($result->metricsBefore, JSON_UNESCAPED_UNICODE);

			if ($dry) {
				$result->status = ProcessorResult::STATUS_OK;
				$result->message = 'dry-run: файл не менялся';
				$log['METHOD'] = self::METHOD_NONE;
				$this->writeLog($log, $result);
				return $result;
			}

			if ($verdict->zone === QualityVerdict::OK) {
				$result->status = ProcessorResult::STATUS_OK;
				$log['METHOD'] = self::METHOD_NONE;
				$this->writeLog($log, $result);
				return $result;
			}

			if ($verdict->zone === QualityVerdict::REJECTED) {
				$result->status = ProcessorResult::STATUS_REJECTED;
				$result->message = 'Отклонено детектором: ' . implode(', ', $verdict->problems);
				$log['METHOD'] = self::METHOD_NONE;
				$this->writeLog($log, $result);
				return $result;
			}

			if ($fileId > 0 && $this->isMarkedEnhanced($fileId)) {
				$result->status = ProcessorResult::STATUS_SKIPPED_MARKED;
				$result->method = self::METHOD_SKIP;
				$result->message = 'Файл уже улучшен ранее (маркер в описании), пропуск';
				$log['METHOD'] = self::METHOD_SKIP;
				$this->writeLog($log, $result);
				return $result;
			}

			if ($verdict->zone === QualityVerdict::FIX_LOCAL) {
				$this->fixLocal($path, $fileId, $verdict, $metricsBefore, $result, $log);
			} elseif ($verdict->zone === QualityVerdict::ENHANCE) {
				$this->enhance($path, $fileId, $verdict, $metricsBefore, $result, $log);
			}
		} catch (\Throwable $e) {
			$result->status = ProcessorResult::STATUS_ERROR;
			$result->message = $e->getMessage();
			$log['METHOD'] = $result->method !== '' ? $result->method : self::METHOD_NONE;
		}

		$this->writeLog($log, $result);
		return $result;
	}

	// ------------------------------------------------------------ fix_local

	/**
	 * GD-коррекция только по проблемным метрикам. Каждая операция применяется к копии,
	 * оценивается контрольным детектом по целевой метрике и принимается только при улучшении.
	 */
	private function fixLocal(
		string $path,
		int $fileId,
		QualityVerdict $verdict,
		QualityMetrics $metricsBefore,
		ProcessorResult $result,
		array &$log
	): void {
		$gd = $this->loadGd($path);
		$current = $metricsBefore;

		foreach ($verdict->problems as $problem) {
			$op = $this->correctionFor($problem);
			if ($op === null) {
				continue;
			}
			$candidate = $this->copyGd($gd);
			if ($candidate === null) {
				break;
			}
			$op($candidate);
			try {
				$candidateMetrics = $this->detector->analyzeGd($candidate);
				if ($this->improved($problem, $current, $candidateMetrics)) {
					imagedestroy($gd);
					$gd = $candidate;
					$current = $candidateMetrics;
					$result->steps[$problem] = true;
				} else {
					imagedestroy($candidate);
					$result->steps[$problem] = false;
				}
			} catch (\Throwable $e) {
				imagedestroy($candidate);
				$result->steps[$problem] = false;
			}
		}

		$accepted = array_filter($result->steps);
		if (empty($accepted)) {
			imagedestroy($gd);
			$result->status = ProcessorResult::STATUS_ENHANCE_FAILED;
			$result->method = self::METHOD_FIX_LOCAL;
			$result->message = 'Локальная коррекция не улучшила метрики — файл не изменён';
			$log['METHOD'] = self::METHOD_FIX_LOCAL;
			return;
		}

		$this->saveGd($gd, $path);
		imagedestroy($gd);
		if ($fileId > 0) {
			$this->updateFileSize($fileId, $path);
		}

		$result->status = ProcessorResult::STATUS_FIXED;
		$result->method = self::METHOD_FIX_LOCAL;
		$result->verdictAfter = $this->detector->decide($current, $this->thresholds)->toArray();
		$result->metricsAfter = $current->toArray();
		$log['METHOD'] = self::METHOD_FIX_LOCAL;
		$log['METRICS_AFTER'] = (string)json_encode($result->metricsAfter, JSON_UNESCAPED_UNICODE);
	}

	/** Корректирующая операция для проблемной метрики (null — коррекции нет). */
	private function correctionFor(string $problem): ?\Closure
	{
		switch ($problem) {
			case 'noise':
				// сглаживание: медианный/гладкий фильтр GD
				return static function (\GdImage $gd): void {
					imagefilter($gd, IMG_FILTER_SMOOTH, 6);
				};
			case 'sharpness':
				// нерезкое маскирование (unsharp mask): ядр повышения локальной резкости
				return static function (\GdImage $gd): void {
					imageconvolution($gd, [[0.0, -1.0, 0.0], [-1.0, 5.0, -1.0], [0.0, -1.0, 0.0]], 1.0, 0.0);
				};
			case 'exposure':
				// растяжение гистограммы (автоуровни): убирает выбитые хвосты
				return static function (\GdImage $gd): void {
					self::autoLevels($gd);
				};
			case 'contrast':
				// контраст: в GD отрицательное значение усиливает контраст
				return static function (\GdImage $gd): void {
					imagefilter($gd, IMG_FILTER_CONTRAST, -8);
				};
		}
		return null;
	}

	/** Автоуровни: линейное растяжение гистограммы яркости на диапазон 1..99 перцентиль. */
	private static function autoLevels(\GdImage $gd): void
	{
		$w = imagesx($gd);
		$h = imagesy($gd);
		$total = max(1, $w * $h);
		$hist = array_fill(0, 256, 0);
		for ($y = 0; $y < $h; $y++) {
			for ($x = 0; $x < $w; $x++) {
				$rgb = imagecolorat($gd, $x, $y);
				$lum = (int)(((($rgb >> 16) & 0xFF) * 299 + (($rgb >> 8) & 0xFF) * 587 + ($rgb & 0xFF) * 114) / 1000);
				$hist[$lum]++;
			}
		}
		$lowCut = $total / 100;
		$highCut = $total / 100;
		$low = 0;
		$acc = 0;
		while ($low < 255 && ($acc += $hist[$low]) < $lowCut) {
			$low++;
		}
		$high = 255;
		$acc = 0;
		while ($high > $low && ($acc += $hist[$high]) < $highCut) {
			$high--;
		}
		if ($high - $low < 10) {
			return; // диапазон слишком узок — растяжение только навредит
		}
		$lut = [];
		$span = $high - $low;
		for ($v = 0; $v < 256; $v++) {
			$lut[$v] = (int)max(0, min(255, round(($v - $low) * 255 / $span)));
		}
		for ($y = 0; $y < $h; $y++) {
			for ($x = 0; $x < $w; $x++) {
				$rgb = imagecolorat($gd, $x, $y);
				imagesetpixel($gd, $x, $y, (($lut[($rgb >> 16) & 0xFF] << 16)
					| ($lut[($rgb >> 8) & 0xFF] << 8)
					| $lut[$rgb & 0xFF]));
			}
		}
	}

	// ------------------------------------------------------------ enhance

	/**
	 * Улучшение провайдером: оригинал сохраняется в каталог оригиналов, результат оценивается
	 * контрольным детектом; без улучшения — enhance_failed, файл не трогается.
	 */
	private function enhance(
		string $path,
		int $fileId,
		QualityVerdict $verdict,
		QualityMetrics $metricsBefore,
		ProcessorResult $result,
		array &$log
	): void {
		$result->method = self::METHOD_ENHANCE;
		$result->provider = $this->enhancer->code();
		$log['METHOD'] = self::METHOD_ENHANCE;
		$log['PROVIDER'] = $this->enhancer->code();

		$content = (string)(new File($path))->getContents();
		if ($content === '') {
			throw new QualityException('Файл пуст: ' . $path);
		}

		$originalPath = $this->saveOriginal($path, $fileId, $content);
		$result->originalPath = $originalPath;
		$log['ORIGINAL_PATH'] = $originalPath;

		$enhancedBytes = $this->enhancer->enhance($content);
		$gd = @imagecreatefromstring($enhancedBytes);
		if ($gd === false) {
			$result->status = ProcessorResult::STATUS_ENHANCE_FAILED;
			$result->message = 'Провайдер вернул не изображение — файл не изменён';
			return;
		}

		try {
			$metricsAfter = $this->detector->analyzeGd($gd);
			$after = $this->detector->decide($metricsAfter, $this->thresholds);

			// принимаем, если хотя бы одна проблемная метрика улучшилась и зона не стала хуже
			$better = QualityVerdict::ORDER[$after->zone] <= QualityVerdict::ORDER[$verdict->zone]
				&& $this->anyProblemImproved($verdict->problems, $metricsBefore, $metricsAfter);
			if (!$better) {
				imagedestroy($gd);
				$result->status = ProcessorResult::STATUS_ENHANCE_FAILED;
				$result->message = 'Улучшение не дало прироста качества — файл не изменён';
				return;
			}

			file_put_contents($path, $enhancedBytes);
			if ($fileId > 0) {
				$this->updateFileSize($fileId, $path);
				$this->appendEnhancedMarker($fileId);
			}

			$result->status = ProcessorResult::STATUS_ENHANCED;
			$result->verdictAfter = $after->toArray();
			$result->metricsAfter = $metricsAfter->toArray();
			$log['METRICS_AFTER'] = (string)json_encode($result->metricsAfter, JSON_UNESCAPED_UNICODE);
		} finally {
			if (isset($gd) && $gd instanceof \GdImage) {
				imagedestroy($gd);
			}
		}
	}

	// ------------------------------------------------------------ сервисные

	/** @return array{0:string,1:int} путь к файлу и CFile-ID (0, если путь задан напрямую) */
	private function resolvePath(int|string $image): array
	{
		if (is_int($image) || ctype_digit((string)$image)) {
			$file = \CFile::GetByID((int)$image)->Fetch();
			if ($file === false) {
				throw new QualityException('Файл ID ' . $image . ' не найден в b_file');
			}
			$rel = \CFile::GetPath((int)$image);
			if ($rel === null || $rel === '') {
				throw new QualityException('Не удалось определить путь файла ID ' . $image);
			}
			return [rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/') . $rel, (int)$image];
		}
		return [(string)$image, 0];
	}

	private function loadGd(string $path): \GdImage
	{
		$content = (string)(new File($path))->getContents();
		$gd = @imagecreatefromstring($content);
		if ($gd === false) {
			throw new QualityException('GD не смог прочитать изображение: ' . $path);
		}
		return $gd;
	}

	private function copyGd(\GdImage $src): ?\GdImage
	{
		$w = imagesx($src);
		$h = imagesy($src);
		$copy = imagecreatetruecolor($w, $h);
		if ($copy === false) {
			return null;
		}
		imagecopy($copy, $src, 0, 0, 0, 0, $w, $h);
		return $copy;
	}

	/** Целевая метрика улучшилась на значимую величину. */
	private function improved(string $problem, QualityMetrics $before, QualityMetrics $after): bool
	{
		return match ($problem) {
			'sharpness' => $after->sharpness >= $before->sharpness + self::EPS_SHARPNESS,
			'noise' => $after->noise <= $before->noise - self::EPS_NOISE,
			'exposure' => $after->clipped <= $before->clipped - self::EPS_CLIPPED,
			'contrast' => $after->contrast >= $before->contrast + self::EPS_CONTRAST,
			default => false,
		};
	}

	private function anyProblemImproved(array $problems, QualityMetrics $before, QualityMetrics $after): bool
	{
		foreach ($problems as $problem) {
			if ($this->improved($problem, $before, $after)) {
				return true;
			}
		}
		return false;
	}

	/** Сохраняет GD в файл с сохранением формата по расширению. */
	private function saveGd(\GdImage $gd, string $path): void
	{
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		$ok = match ($ext) {
			'png' => imagepng($gd, $path),
			'gif' => imagegif($gd, $path),
			'webp' => imagewebp($gd, $path),
			default => imagejpeg($gd, $path, $this->jpegQuality),
		};
		if ($ok === false) {
			throw new QualityException('Не удалось сохранить изображение: ' . $path);
		}
	}

	/** Оригинал для отката: каталог <storage>/quality_originals, имя file_<ID|hash>_<basename>. */
	private function saveOriginal(string $path, int $fileId, string $content): string
	{
		if (!is_dir($this->originalsDir) && !mkdir($this->originalsDir, 0775, true) && !is_dir($this->originalsDir)) {
			throw new QualityException('Не удалось создать каталог оригиналов: ' . $this->originalsDir);
		}
		$name = 'file_' . ($fileId > 0 ? $fileId : substr(md5($path), 0, 8)) . '_' . basename($path);
		$target = $this->originalsDir . '/' . $name;
		if (!file_put_contents($target, $content)) {
			throw new QualityException('Не удалось сохранить оригинал: ' . $target);
		}
		// путь относительно DOCUMENT_ROOT — как принято в модуле для хранения в базе
		$docRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
		return strpos($target, $docRoot) === 0 ? (string)substr($target, strlen($docRoot)) : $target;
	}

	private function updateFileSize(int $fileId, string $path): void
	{
		$size = (int)filesize($path);
		FileTable::update($fileId, ['FILE_SIZE' => $size]);
	}

	private function isMarkedEnhanced(int $fileId): bool
	{
		$file = \CFile::GetByID($fileId)->Fetch();
		return $file !== false && strpos((string)($file['DESCRIPTION'] ?? ''), self::MARKER) !== false;
	}

	/** Добавляет маркер улучшения в DESCRIPTION файла b_file (CFile::UpdateDesc перезаписывает поле). */
	private function appendEnhancedMarker(int $fileId): void
	{
		$file = \CFile::GetByID($fileId)->Fetch();
		if ($file === false) {
			return;
		}
		$desc = trim((string)($file['DESCRIPTION'] ?? ''));
		if (strpos($desc, self::MARKER) !== false) {
			return;
		}
		\CFile::UpdateDesc($fileId, ($desc !== '' ? $desc . ' ' : '') . self::MARKER);
	}

	/** Запись в журнал качества; сбой журнала не отменяет результат обработки. */
	private function writeLog(array $log, ProcessorResult $result): void
	{
		try {
			$log['METRICS_BEFORE'] = $log['METRICS_BEFORE'] ?? (string)json_encode($result->metricsBefore, JSON_UNESCAPED_UNICODE);
			$log['MESSAGE'] = $result->message;
			$log['DATE_CREATE'] = new \Bitrix\Main\Type\DateTime();
			LogTable::add($log);
		} catch (\Throwable $e) {
			// журнал не критичен для обработки; подробности — в result.message не дублируем
		}
	}
}
