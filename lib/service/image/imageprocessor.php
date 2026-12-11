<?php
namespace Abcwww\Imageimport\Service\Image;

use Abcwww\Imageimport\Dto\ImageSettings;

/** Обработка картинок через GD: декодирование, обрезка полей, перекодирование. */
final class ImageProcessor
{
	/**
	 * Декодирует изображение и кладёт его на белый фон (убирает альфу).
	 * Возвращает null, если данные не декодируются.
	 */
	public static function decode(string $binary): ?\GdImage
	{
		$im = @imagecreatefromstring($binary);
		if (!$im instanceof \GdImage) {
			return null;
		}
		return self::flattenOnWhite($im);
	}

	/** Плоское truecolor-изображение на белом фоне. Исходник уничтожается. */
	public static function flattenOnWhite(\GdImage $src): \GdImage
	{
		$w = imagesx($src);
		$h = imagesy($src);
		$dst = imagecreatetruecolor($w, $h);
		imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
		imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
		imagedestroy($src);
		return $dst;
	}

	/**
	 * Обрезка однотонных полей. Фон определяется по четырём углам; если фон неоднородный — не режем.
	 *
	 * @return array{0:?\GdImage,1:bool|string} [изображение (null, если предмета нет), false | true | описание]
	 */
	public static function trimMargins(\GdImage $im, ImageSettings $settings): array
	{
		$w = imagesx($im);
		$h = imagesy($im);
		$tol = $settings->trimBgTol;

		// уменьшенная копия для быстрого анализа
		$k = min(1.0, 300 / max($w, $h));
		$sw = max(1, (int)round($w * $k));
		$sh = max(1, (int)round($h * $k));
		$small = imagescale($im, $sw, $sh, IMG_BILINEAR_FIXED);
		if (!$small instanceof \GdImage) {
			return [$im, false];
		}

		$corners = [
			self::rgbAt($small, 0, 0),
			self::rgbAt($small, $sw - 1, 0),
			self::rgbAt($small, 0, $sh - 1),
			self::rgbAt($small, $sw - 1, $sh - 1),
		];
		$bg = [0.0, 0.0, 0.0];
		foreach ($corners as $c) {
			for ($i = 0; $i < 3; $i++) {
				$bg[$i] += $c[$i] / 4;
			}
		}
		foreach ($corners as $c) {
			if (self::colorDistance($c, $bg) > $tol) {
				imagedestroy($small);
				return [$im, false];            // фон неоднородный — оставляем как есть
			}
		}

		$minX = $sw;
		$minY = $sh;
		$maxX = -1;
		$maxY = -1;
		for ($y = 0; $y < $sh; $y++) {
			for ($x = 0; $x < $sw; $x++) {
				if (self::colorDistance(self::rgbAt($small, $x, $y), $bg) > $tol) {
					if ($x < $minX) { $minX = $x; }
					if ($x > $maxX) { $maxX = $x; }
					if ($y < $minY) { $minY = $y; }
					if ($y > $maxY) { $maxY = $y; }
				}
			}
		}
		imagedestroy($small);

		if ($maxX < 0) {
			imagedestroy($im);
			return [null, false];               // весь кадр — фон
		}

		// координаты в оригинале
		$x0 = (int)floor($minX / $k);
		$y0 = (int)floor($minY / $k);
		$x1 = (int)ceil(($maxX + 1) / $k);
		$y1 = (int)ceil(($maxY + 1) / $k);

		$margins = [$x0 / $w, $y0 / $h, ($w - $x1) / $w, ($h - $y1) / $h];
		if (max($margins) <= $settings->trimMinMargin) {
			return [$im, false];
		}

		$pad = (int)round(max($x1 - $x0, $y1 - $y0) * $settings->trimPadding);
		$x0 = max(0, $x0 - $pad);
		$y0 = max(0, $y0 - $pad);
		$x1 = min($w, $x1 + $pad);
		$y1 = min($h, $y1 + $pad);

		$cropped = imagecrop($im, ['x' => $x0, 'y' => $y0, 'width' => $x1 - $x0, 'height' => $y1 - $y0]);
		if (!$cropped instanceof \GdImage) {
			return [$im, false];
		}
		imagedestroy($im);
		return [$cropped, true];
	}

	/** Центрирует изображение на белом квадратном холсте со стороной $side. Исходник уничтожается. */
	public static function padToSquare(\GdImage $im, int $side): \GdImage
	{
		$w = imagesx($im);
		$h = imagesy($im);
		$dst = imagecreatetruecolor($side, $side);
		imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
		imagecopy($dst, $im, intdiv($side - $w, 2), intdiv($side - $h, 2), 0, 0, $w, $h);
		imagedestroy($im);
		return $dst;
	}

	/** Сохраняет JPEG на диск. Бросает исключение, если записать не удалось. */
	public static function saveJpeg(\GdImage $im, string $path, int $quality): void
	{
		if (@imagejpeg($im, $path, $quality) === false || !is_file($path)) {
			throw new \RuntimeException('Не удалось сохранить файл «' . $path . '» — проверьте права на запись в каталоге.');
		}
	}

	/** Пишет копию во временный JPEG и возвращает его путь. @throws \Abcwww\Imageimport\Service\Exception\StorageException */
	public static function toTempJpeg(\GdImage $im, int $quality = 90): string
	{
		$tmp = TempFile::create('abcwii_', 'jpg');
		imagejpeg($im, $tmp, $quality);
		return $tmp;
	}

	/**
	 * Пишет оригинальные байты скачанного файла во временный файл с правильным расширением.
	 * Распознавание текста идёт по оригиналу: перекодирование меняет шум tesseract
	 * и может «съесть» найденные ранее символы.
	 * @throws \Abcwww\Imageimport\Service\Exception\StorageException
	 */
	public static function toTempOriginal(string $binary): string
	{
		$info = @getimagesizefromstring($binary);
		$types = [
			IMAGETYPE_JPEG => 'jpg',
			IMAGETYPE_PNG => 'png',
			IMAGETYPE_GIF => 'gif',
			IMAGETYPE_WEBP => 'webp',
		];
		$tmp = TempFile::create('abcwii_src_', $types[$info[2] ?? IMAGETYPE_JPEG] ?? 'jpg');
		file_put_contents($tmp, $binary);
		return $tmp;
	}

	/** @return array{0:int,1:int,2:int} */
	private static function rgbAt(\GdImage $im, int $x, int $y): array
	{
		$c = imagecolorat($im, $x, $y);
		return [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
	}

	/** @param array{0:float,1:float,2:float}|array{0:int,1:int,2:int} $a */
	private static function colorDistance(array $a, array $b): float
	{
		return max(abs($a[0] - $b[0]), abs($a[1] - $b[1]), abs($a[2] - $b[2]));
	}
}
