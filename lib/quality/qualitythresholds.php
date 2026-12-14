<?php
namespace Abcwww\Imageimport\Quality;

/**
 * Пороги трёх зон по каждой метрике. Заполняются из настроек модуля (ModuleOptions::qualityThresholds()).
 * Границы «коридора» (fix_local) — между ok-порогом и enhance-порогом;
 * всё хуже enhance-порога уходит в enhance, критические значения — в rejected.
 */
final class QualityThresholds
{
	// Резкость (дисперсия Лапласиана), больше — лучше.
	public float $sharpnessOk = 120.0;
	public float $sharpnessFix = 40.0;
	public float $sharpnessReject = 12.0;

	// Шум (средняя разница со сглаженной копией), меньше — лучше.
	public float $noiseOk = 4.0;
	public float $noiseFix = 10.0;

	// Доля выбитых пикселей, меньше — лучше.
	public float $clippedOk = 0.05;
	public float $clippedFix = 0.12;

	// Контраст (std яркости), больше — лучше.
	public float $contrastOk = 30.0;
	public float $contrastFix = 15.0;

	// Минимальная ширина, меньше — rejected.
	public int $minWidth = 800;
}
