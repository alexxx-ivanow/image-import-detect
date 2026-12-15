<?php
namespace Abcwww\Imageimport\Quality;

use Bitrix\Main\IO\File;
use Bitrix\Main\IO\IOException;

/**
 * Детектирование качества изображения: чистый PHP + GD, без внешних зависимостей.
 *
 * Ничего не знает о настройках и БД: на вход — путь к файлу (или CFile-ID),
 * на выход — QualityMetrics. Разбор зон по порогам — decide().
 */
final class Detector
{
	/** Гаусс-сглаживание для оценки шума. */
	private const BLUR_ITERATIONS = 1;

	/** Допуск однородности светлого фона (по углам), единицы яркости. */
	private const BG_TOLERANCE = 15;

	/** Ядро Лапласа для свёртки imageconvolution(). */
	private const LAPLACE = [[0.0, -1.0, 0.0], [-1.0, 4.0, -1.0], [0.0, -1.0, 0.0]];

	/**
	 * @param int|string $image путь к файлу или CFile-ID
	 * @throws QualityException файл не найден, не картинка или GD не может его открыть
	 */
	public function analyze(int|string $image): QualityMetrics
	{
		$path = $this->resolvePath($image);
		$gd = $this->loadImage($path);
		try {
			return $this->analyzeGd($gd);
		} finally {
			imagedestroy($gd);
		}
	}

	/**
	 * Метрики по готовому GD-изображению: контрольный детект кандидатов Processor'а
	 * без записи на диск. Исходное изображение не изменяется.
	 */
	public function analyzeGd(\GdImage $gd): QualityMetrics
	{
		$metrics = new QualityMetrics();
		$metrics->width = imagesx($gd);
		$metrics->height = imagesy($gd);
		$this->measure($gd, $metrics);
		return $metrics;
	}

	/**
	 * Разбор зон по порогам. Возвращает вердикт с «худшей» зоной и списком проблемных метрик.
	 * Порядок проверки — от rejected к ok: попадание в узкий диапазон фиксируется один раз.
	 */
	public function decide(QualityMetrics $m, QualityThresholds $t): QualityVerdict
	{
		$problems = [];
		$zones = [];

		// разрешение: меньше минимума — rejected, метрика дальше не важна
		if ($m->width < $t->minWidth) {
			return new QualityVerdict(QualityVerdict::REJECTED, ['width']);
		}

		// резкость: >= ok | >= fix (fix_local) | >= reject (enhance) | < reject (rejected)
		if ($m->sharpness < $t->sharpnessReject) {
			$zones[] = QualityVerdict::REJECTED;
			$problems[] = 'sharpness';
		} elseif ($m->sharpness < $t->sharpnessFix) {
			$zones[] = QualityVerdict::ENHANCE;
			$problems[] = 'sharpness';
		} elseif ($m->sharpness < $t->sharpnessOk) {
			$zones[] = QualityVerdict::FIX_LOCAL;
			$problems[] = 'sharpness';
		}

		// шум: <= ok | <= fix (fix_local) | иначе enhance
		if ($m->noise > $t->noiseFix) {
			$zones[] = QualityVerdict::ENHANCE;
			$problems[] = 'noise';
		} elseif ($m->noise > $t->noiseOk) {
			$zones[] = QualityVerdict::FIX_LOCAL;
			$problems[] = 'noise';
		}

		// экспозиция (доля выбитых пикселей): <= ok | <= fix (fix_local) | иначе enhance
		if ($m->clipped > $t->clippedFix) {
			$zones[] = QualityVerdict::ENHANCE;
			$problems[] = 'exposure';
		} elseif ($m->clipped > $t->clippedOk) {
			$zones[] = QualityVerdict::FIX_LOCAL;
			$problems[] = 'exposure';
		}

		// контраст: >= ok | >= fix (fix_local) | иначе enhance
		if ($m->contrast < $t->contrastFix) {
			$zones[] = QualityVerdict::ENHANCE;
			$problems[] = 'contrast';
		} elseif ($m->contrast < $t->contrastOk) {
			$zones[] = QualityVerdict::FIX_LOCAL;
			$problems[] = 'contrast';
		}

		return new QualityVerdict(QualityVerdict::worst($zones), $problems);
	}

	/** CFile-ID -> путь; путь возвращается как есть (плюс проверка существования). */
	private function resolvePath(int|string $image): string
	{
		if (is_int($image) || ctype_digit((string)$image)) {
			$file = \CFile::GetByID((int)$image)->Fetch();
			if ($file === false) {
				throw new QualityException('Файл ID ' . $image . ' не найден в b_file');
			}
			$path = \CFile::GetPath((int)$image);
			if ($path === null || $path === '') {
				throw new QualityException('Не удалось определить путь файла ID ' . $image);
			}
			return rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/') . $path;
		}
		return (string)$image;
	}

	private function loadImage(string $path): \GdImage
	{
		if (!class_exists('GdImage')) {
			throw new QualityException('Расширение GD не установлено');
		}
		$file = new File($path);
		if (!$file->isExists()) {
			throw new QualityException('Файл не найден: ' . $path);
		}
		$content = (string)$file->getContents();
		if ($content === '') {
			throw new QualityException('Файл пуст: ' . $path);
		}
		$gd = @imagecreatefromstring($content);
		if ($gd === false) {
			throw new QualityException('GD не смог прочитать изображение: ' . $path);
		}
		return $gd;
	}

	/** Считает резкость, шум, экспозицию и контраст по яркостной версии изображения. */
	private function measure(\GdImage $gd, QualityMetrics $metrics): void
	{
		$gray = $this->toGrayscale($gd);
		try {
			// Порядок важен: laplacianVariance применяет свёртку к изображению (мутирует его),
			// поэтому шум и гистограмма считаются по нетронутой копии до свёртки.
			$metrics->noise = $this->noiseLevel($gray);
			$this->histogramStats($gray, $metrics);
			$metrics->sharpness = $this->laplacianVariance($gray);
		} finally {
			imagedestroy($gray);
		}
	}

	/** Яркостная копия изображения в палитре оттенков серого (64 уровня — достаточно для гистограммы). */
	private function toGrayscale(\GdImage $src): \GdImage
	{
		$w = imagesx($src);
		$h = imagesy($src);
		$gray = imagecreatetruecolor($w, $h);
		if ($gray === false) {
			throw new QualityException('GD не создал копию изображения');
		}
		// 64 уровня яркости: точности достаточно для Лапласа/гистограммы, память экономится вдвое
		$ramp = [];
		for ($i = 0; $i < 64; $i++) {
			$c = (int)round($i * 255 / 63);
			$ramp[$i] = imagecolorallocate($gray, $c, $c, $c);
		}
		for ($y = 0; $y < $h; $y++) {
			for ($x = 0; $x < $w; $x++) {
				$rgb = imagecolorat($src, $x, $y);
				$r = ($rgb >> 16) & 0xFF;
				$g = ($rgb >> 8) & 0xFF;
				$b = $rgb & 0xFF;
				$level = (int)(($r * 299 + $g * 587 + $b * 114) / 1000 / 4);
				imagesetpixel($gray, $x, $y, $ramp[$level]);
			}
		}
		return $gray;
	}

	/** Вариация Лапласиана: свёртка ядром Лапласа + дисперсия результата. */
	private function laplacianVariance(\GdImage $gray): float
	{
		$w = imagesx($gray);
		$h = imagesy($gray);
		// imageconvolution работает с RGB; на сером изображении R=G=B, берём один канал
		if (!imageconvolution($gray, self::LAPLACE, 1.0, 0.0)) {
			throw new QualityException('imageconvolution недоступна');
		}
		$sum = 0.0;
		$sumSq = 0.0;
		$count = max(1, ($w - 2) * ($h - 2));
		for ($y = 1; $y < $h - 1; $y++) {
			for ($x = 1; $x < $w - 1; $x++) {
				$rgb = imagecolorat($gray, $x, $y);
				// после свёртки значения могут уйти за 0..255, GD их клипует — считаем по R-каналу
				$v = (($rgb >> 16) & 0xFF) - 127; // центрирование: фон серого изображения ~127
				$sum += $v;
				$sumSq += $v * $v;
			}
		}
		$mean = $sum / $count;
		return max(0.0, $sumSq / $count - $mean * $mean);
	}

	/** Средняя абсолютная разница между изображением и его гаусс-сглаженной копией. */
	private function noiseLevel(\GdImage $gray): float
	{
		$w = imagesx($gray);
		$h = imagesy($gray);
		$smooth = imagecreatetruecolor($w, $h);
		if ($smooth === false) {
			throw new QualityException('GD не создал сглаженную копию');
		}
		try {
			imagecopy($smooth, $gray, 0, 0, 0, 0, $w, $h);
			for ($i = 0; $i < self::BLUR_ITERATIONS; $i++) {
				if (!imagefilter($smooth, IMG_FILTER_GAUSSIAN_BLUR)) {
					throw new QualityException('imagefilter GAUSSIAN_BLUR недоступна');
				}
			}
			$diff = 0.0;
			$count = max(1, $w * $h);
			for ($y = 0; $y < $h; $y++) {
				for ($x = 0; $x < $w; $x++) {
					$a = (($rgb = imagecolorat($gray, $x, $y)) >> 16) & 0xFF;
					$b = (($rgb2 = imagecolorat($smooth, $x, $y)) >> 16) & 0xFF;
					$diff += abs($a - $b);
				}
			}
			return $diff / $count;
		} finally {
			imagedestroy($smooth);
		}
	}

	/** Гистограмма яркости: доля выбитых пикселей и среднеквадратичное отклонение яркости. */
	private function histogramStats(\GdImage $gray, QualityMetrics $metrics): void
	{
		$w = imagesx($gray);
		$h = imagesy($gray);
		$count = max(1, $w * $h);
		$background = $this->backgroundLuminance($gray);
		$clipped = 0;
		$sum = 0.0;
		$sumSq = 0.0;
		for ($y = 0; $y < $h; $y++) {
			for ($x = 0; $x < $w; $x++) {
				$v = (imagecolorat($gray, $x, $y) >> 16) & 0xFF;
				// светлый однородный фон студийного фото — не «выбитые» пиксели:
				// пересветом считаем только то, что ярче 245 И заметно отличается от фона
				if (($v > 245 && abs($v - $background) > self::BG_TOLERANCE) || $v < 10) {
					$clipped++;
				}
				$sum += $v;
				$sumSq += $v * $v;
			}
		}
		$metrics->clipped = $clipped / $count;
		$mean = $sum / $count;
		$metrics->contrast = sqrt(max(0.0, $sumSq / $count - $mean * $mean));
	}

	/**
	 * Яркость фона по углам изображения (как в обрезке полей импорта):
	 * если углы однородные и светлые — товар снят на светлом фоне, и белый фон не дефект.
	 * Возвращает -1000, когда светлого однородного фона нет (тогда работает честный порог >245).
	 */
	private function backgroundLuminance(\GdImage $gray): int
	{
		$w = imagesx($gray);
		$h = imagesy($gray);
		$corner = static function (int $x, int $y) use ($gray): array {
			$values = [];
			for ($dy = 0; $dy < 5; $dy++) {
				for ($dx = 0; $dx < 5; $dx++) {
					$values[] = (imagecolorat($gray, $x + $dx, $y + $dy) >> 16) & 0xFF;
				}
			}
			return $values;
		};
		$samples = array_merge(
			$corner(0, 0),
			$corner(max(0, $w - 5), 0),
			$corner(0, max(0, $h - 5)),
			$corner(max(0, $w - 5), max(0, $h - 5))
		);
		$mean = array_sum($samples) / count($samples);
		$deviation = 0.0;
		foreach ($samples as $v) {
			$deviation = max($deviation, abs($v - $mean));
		}
		return ($deviation <= self::BG_TOLERANCE && $mean > 200) ? (int)round($mean) : -1000;
	}
}
