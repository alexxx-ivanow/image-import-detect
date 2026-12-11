<?php
namespace Abcwww\Imageimport\Service\Watermark;

use Abcwww\Imageimport\Dto\WatermarkVerdict;

/**
 * Последовательность детекторов: картинка проверяется по порядку, первый найденный знак останавливает цепочку.
 * Так дешёвый OCR стоит перед платным AI — до AI доходят только картинки, которые OCR пропустил.
 */
final class ChainDetector implements WatermarkDetectorInterface
{
	/** @var WatermarkDetectorInterface[] */
	private array $detectors;

	/** @param WatermarkDetectorInterface[] $detectors */
	public function __construct(array $detectors = [])
	{
		$this->detectors = $detectors;
	}

	public function detect(string $imagePath): ?WatermarkVerdict
	{
		foreach ($this->detectors as $detector) {
			$verdict = $detector->detect($imagePath);
			if ($verdict !== null && $verdict->found) {
				return $verdict;
			}
		}
		return null;
	}
}
