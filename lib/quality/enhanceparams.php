<?php
namespace Abcwww\Imageimport\Quality;

/**
 * Параметры улучшения изображений у провайдера (этап enhance).
 * Заполняются из настроек модуля (ModuleOptions::qualityEnhanceParams()).
 */
final class EnhanceParams
{
	/** Коэффициент апскейла: 2 или 4. */
	public int $scale = 2;
	/** Модель апскейла провайдера, например RealESRGAN_x4plus. */
	public string $model = 'RealESRGAN_x4plus';
	/** Улучшение лиц (face restoration). */
	public bool $face = false;
}
