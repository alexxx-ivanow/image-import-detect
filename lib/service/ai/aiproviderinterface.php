<?php
namespace Abcwww\Imageimport\Service\Ai;

use Abcwww\Imageimport\Dto\WatermarkVerdict;

/**
 * Стратегия проверки водяных знаков силами AI-провайдера.
 * Новый провайдер — класс, реализующий этот интерфейс, и одна строка в AiProviderFactory.
 */
interface AiProviderInterface
{
	/** Код провайдера в настройках модуля (gigachat, openai, anthropic). */
	public function getCode(): string;

	/** Название для интерфейса (GigaChat, OpenAI, Anthropic). */
	public function getTitle(): string;

	/**
	 * Проверяет картинку на водяные знаки.
	 * @throws AiProviderException ошибка API или транспорта
	 * @throws AiConfigurationException провайдер не настроен
	 */
	public function checkWatermark(string $imagePath): WatermarkVerdict;
}
