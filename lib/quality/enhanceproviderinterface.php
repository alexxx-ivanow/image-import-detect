<?php
namespace Abcwww\Imageimport\Quality;

/**
 * Провайдер улучшения изображений (апскейл/восстановление).
 * Реализации не знают о Битриксе: на вход — бинарное содержимое картинки, на выход — улучшенное.
 * Все ошибки провайдера — QualityException с кодом ответа в тексте.
 */
interface EnhanceProviderInterface
{
	/** Код провайдера для журнала качества (genapi, fake...). */
	public function code(): string;

	/** @return string бинарное содержимое улучшенного изображения */
	public function enhance(string $imageBytes): string;
}
