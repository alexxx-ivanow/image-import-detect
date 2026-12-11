<?php
namespace Abcwww\Imageimport\Service\Watermark;

use Abcwww\Imageimport\Dto\WatermarkVerdict;

/** Детектор водяных знаков: по файлу картинки возвращает заключение или null, если знак не найден. */
interface WatermarkDetectorInterface
{
	public function detect(string $imagePath): ?WatermarkVerdict;
}
