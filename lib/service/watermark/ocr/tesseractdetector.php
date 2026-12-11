<?php
namespace Abcwww\Imageimport\Service\Watermark\Ocr;

use Abcwww\Imageimport\Dto\WatermarkVerdict;
use Abcwww\Imageimport\Service\Image\ImageProcessor;
use Abcwww\Imageimport\Service\Image\TempFile;
use Abcwww\Imageimport\Service\Watermark\WatermarkDetectorInterface;

/**
 * Поиск водяных знаков распознаванием текста (tesseract): домены, ©, названия фотостоков.
 *
 * Лёгкий режим ($deep = false): один проход по оригиналу. Быстро, ловит явные копирайты.
 * Тщательный режим ($deep = true): дополнительно увеличенная контрастная копия и вырезки углов.
 * Заметно дольше, рассчитан на мелкие и полупрозрачные знаки.
 */
final class TesseractDetector implements WatermarkDetectorInterface
{
	public const SOURCE = 'OCR';

	private const LOOKALIKE = [
		'а' => 'a', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'у' => 'y',
		'х' => 'x', 'к' => 'k', 'м' => 'm', 'т' => 't', 'н' => 'h', 'в' => 'b',
		'А' => 'A', 'Е' => 'E', 'О' => 'O', 'Р' => 'P', 'С' => 'C', 'У' => 'Y',
		'Х' => 'X', 'К' => 'K', 'М' => 'M', 'Т' => 'T', 'Н' => 'H', 'В' => 'B',
	];

	private string $binary;
	private string $langs;
	private bool $deep;
	private string $regex;

	public function __construct(string $binary, string $langs, bool $deep, string $regex)
	{
		$this->binary = $binary !== '' ? $binary : 'tesseract';
		$this->langs = $langs;
		$this->deep = $deep;
		$this->regex = $regex;
	}

	/** Виден ли бинарник tesseract из PHP. */
	public static function isAvailable(string $binary = 'tesseract'): bool
	{
		$path = self::run('command -v ' . escapeshellarg($binary !== '' ? $binary : 'tesseract') . ' 2>/dev/null');
		return $path !== '';
	}

	/** Первая строка вывода «tesseract --version» — например «tesseract 5.3.4». */
	public static function version(string $binary = 'tesseract'): string
	{
		$output = self::run(escapeshellarg($binary !== '' ? $binary : 'tesseract') . ' --version 2>/dev/null');
		$firstLine = (string)strtok($output, "\n");
		return trim($firstLine);
	}

	/** @return string[] коды установленных языков распознавания (eng, rus, …) */
	public static function installedLanguages(string $binary = 'tesseract'): array
	{
		$output = self::run(escapeshellarg($binary !== '' ? $binary : 'tesseract') . ' --list-langs 2>/dev/null');
		$langs = [];
		foreach (preg_split('~\R~', $output) ?: [] as $line) {
			$line = strtolower(trim($line));
			if (preg_match('~^[a-z]{3}(_[a-z]+)?$~', $line)) {
				$langs[] = $line;
			}
		}
		return $langs;
	}

	public function detect(string $path): ?WatermarkVerdict
	{
		if (!$this->deep) {
			return $this->match($this->ocr($path, 11));
		}

		$variants = array_merge($this->contrastCopy($path), $this->cornerCrops($path));
		try {
			foreach ($variants as $variant) {
				foreach ($variant === $path ? [11, 3] : [11] as $psm) {   // фрагменты — только psm 11
					$verdict = $this->match($this->normalize($this->ocr($variant, $psm)));
					if ($verdict !== null) {
						return $verdict;
					}
				}
			}
		} finally {
			foreach ($variants as $variant) {
				if ($variant !== $path) {
					@unlink($variant);
				}
			}
		}
		return null;
	}

	/** @return array{0:string,1:string} [оригинал, путь увеличенной контрастной копии] */
	private function contrastCopy(string $path): array
	{
		$im = @imagecreatefromstring((string)file_get_contents($path));
		if (!$im instanceof \GdImage) {
			return [$path];
		}
		$im = ImageProcessor::flattenOnWhite($im);
		$w = imagesx($im);
		$h = imagesy($im);

		// 2x + grayscale + усиление контраста — «проявляет» полупрозрачные знаки
		$big = imagecreatetruecolor($w * 2, $h * 2);
		imagefill($big, 0, 0, imagecolorallocate($big, 255, 255, 255));
		imagecopyresampled($big, $im, 0, 0, 0, 0, $w * 2, $h * 2, $w, $h);
		imagedestroy($im);
		imagefilter($big, IMG_FILTER_GRAYSCALE);
		imagefilter($big, IMG_FILTER_CONTRAST, -30);
		$tmp = TempFile::create('abcwii_ocr_', 'png');
		imagepng($big, $tmp);
		imagedestroy($big);
		return [$path, $tmp];
	}

	/**
	 * Вырезки углов (водяные знаки почти всегда там): 3x, ч/б, жёсткий контраст.
	 * @return string[] пути временных PNG
	 */
	private function cornerCrops(string $path): array
	{
		$im = @imagecreatefromstring((string)file_get_contents($path));
		if (!$im instanceof \GdImage) {
			return [];
		}
		$im = ImageProcessor::flattenOnWhite($im);
		$w = imagesx($im);
		$h = imagesy($im);

		$cropWidth = max(1, (int)($w * 0.55));
		$cropHeight = max(1, (int)($h * 0.25));
		$regions = [
			[0, $h - $cropHeight, $cropWidth, $cropHeight],               // левый нижний
			[$w - $cropWidth, $h - $cropHeight, $cropWidth, $cropHeight],  // правый нижний (типичное место знака)
			[0, 0, $cropWidth, $cropHeight],                               // левый верхний
			[$w - $cropWidth, 0, $cropWidth, $cropHeight],                 // правый верхний
		];

		$crops = [];
		foreach ($regions as [$x, $y, $rw, $rh]) {
			$crop = imagecrop($im, ['x' => $x, 'y' => $y, 'width' => $rw, 'height' => $rh]);
			if (!$crop instanceof \GdImage) {
				continue;
			}
			$big = imagecreatetruecolor($rw * 3, $rh * 3);
			imagefill($big, 0, 0, imagecolorallocate($big, 255, 255, 255));
			imagecopyresampled($big, $crop, 0, 0, 0, 0, $rw * 3, $rh * 3, $rw, $rh);
			imagedestroy($crop);
			imagefilter($big, IMG_FILTER_GRAYSCALE);
			imagefilter($big, IMG_FILTER_CONTRAST, -60);
			$tmp = TempFile::create('abcwii_ocr_', 'png');
			imagepng($big, $tmp);
			imagedestroy($big);
			$crops[] = $tmp;
		}
		imagedestroy($im);
		return $crops;
	}

	/** Кириллические буквы-двойники -> латиница: eng+rus часто читает латинские надписи «кириллицей». */
	private function normalize(string $text): string
	{
		return strtr($text, self::LOOKALIKE);
	}

	private function match(string $text): ?WatermarkVerdict
	{
		if ($text === '' || $this->regex === '') {
			return null;
		}
		// шум tesseract содержит некорректные байты UTF-8: с модификатором /u preg_match
		// возвращает в этом случае false и не находит даже валидный «©» — чистим текст
		if (@preg_match($this->regex, mb_scrub($text, 'UTF-8'), $m) !== 1) {
			return null;
		}
		return new WatermarkVerdict(true, 'найден текст «' . trim($m[0]) . '»', self::SOURCE);
	}

	private function ocr(string $path, int $psm): string
	{
		$command = sprintf(
			'%s %s stdout -l %s --psm %d 2>/dev/null',
			escapeshellarg($this->binary),
			escapeshellarg($path),
			escapeshellarg($this->langs),
			$psm
		);
		return self::run($command);
	}

	private static function run(string $command): string
	{
		if (!function_exists('shell_exec')) {
			return '';
		}
		try {
			$output = @shell_exec($command);
		} catch (\Throwable $e) {
			return '';
		}
		return is_string($output) ? trim($output) : '';
	}
}
