<?php
namespace Abcwww\Imageimport\Service\Ai;

use Abcwww\Imageimport\Dto\WatermarkVerdict;
use Abcwww\Imageimport\Service\Watermark\WatermarkDetectorInterface;

/** Детектор водяных знаков поверх AI-провайдера: вписывает стратегию в общую цепочку проверки. */
final class AiDetector implements WatermarkDetectorInterface
{
	private AiProviderInterface $provider;

	public function __construct(AiProviderInterface $provider)
	{
		$this->provider = $provider;
	}

	public function detect(string $imagePath): ?WatermarkVerdict
	{
		$verdict = $this->provider->checkWatermark($imagePath);
		return $verdict->found ? $verdict : null;
	}
}
