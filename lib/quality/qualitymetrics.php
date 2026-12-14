<?php
namespace Abcwww\Imageimport\Quality;

/**
 * Метрики качества изображения, посчитанные Detector'ом.
 * Все значения нормированы так, чтобы «больше — лучше» не всегда было верно,
 * поэтому рядом с каждым полем указано направление порога в Decide.
 */
final class QualityMetrics
{
	/** Дисперсия Лапласиана (резкость). Больше — лучше. */
	public float $sharpness = 0.0;
	/** Средняя абсолютная разница с гаусс-сглаженной копией (шум). Меньше — лучше. */
	public float $noise = 0.0;
	/** Доля «выбитых» пикселей (>245 и <10). Меньше — лучше. */
	public float $clipped = 0.0;
	/** Среднеквадратичное отклонение яркости (контраст). Больше — лучше. */
	public float $contrast = 0.0;
	/** Ширина в пикселях. Больше — лучше. */
	public int $width = 0;
	/** Высота в пикселях. */
	public int $height = 0;

	/** @return array{sharpness:float,noise:float,exposure:float,contrast:float,width:int,height:int} вид для лога и отчётов */
	public function toArray(): array
	{
		return [
			'sharpness' => round($this->sharpness, 2),
			'noise' => round($this->noise, 2),
			'exposure' => round($this->clipped, 4),
			'contrast' => round($this->contrast, 2),
			'width' => $this->width,
			'height' => $this->height,
		];
	}

	/** @param array<string, mixed> $data */
	public static function fromArray(array $data): self
	{
		$m = new self();
		$m->sharpness = (float)($data['sharpness'] ?? 0);
		$m->noise = (float)($data['noise'] ?? 0);
		$m->clipped = (float)($data['exposure'] ?? 0);
		$m->contrast = (float)($data['contrast'] ?? 0);
		$m->width = (int)($data['width'] ?? 0);
		$m->height = (int)($data['height'] ?? 0);
		return $m;
	}
}
