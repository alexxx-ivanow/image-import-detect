<?php
namespace Abcwww\Imageimport\Service\Ai;

use Abcwww\Imageimport\Dto\WatermarkVerdict;
use Abcwww\Imageimport\Service\Ai\Http\ClientInterface;
use Abcwww\Imageimport\Service\Ai\Http\Response;
use Abcwww\Imageimport\Service\Ai\Http\SslOptions;
use Abcwww\Imageimport\Service\Ai\Http\ProxyOptions;

/**
 * Общая часть AI-провайдеров: проверка настроек, подготовка картинки, разбор ответа модели.
 * Провайдеру остаётся реализовать askModel() — один запрос к своему API.
 */
abstract class BaseAiProvider implements AiProviderInterface
{
	public const ID = '';
	public const TITLE = '';

	protected AiProviderConfig $config;
	protected ClientInterface $client;

	final public function __construct(AiProviderConfig $config, ClientInterface $client)
	{
		$this->config = $config;
		$this->client = $client;
	}

	final public function getCode(): string
	{
		return static::ID;
	}

	final public function getTitle(): string
	{
		return static::TITLE;
	}

	final public function checkWatermark(string $imagePath): WatermarkVerdict
	{
		$apiKey = $this->config->apiKey;
		if (!$this->config->isConfigured()) {
			throw new AiConfigurationException(
				'AI-провайдер ' . static::TITLE . ' не настроен: укажите ключ и модель в настройках модуля'
			);
		}

		$payload = ImagePayload::fromImage($imagePath);
		try {
			$text = $this->askModel($payload, $apiKey);
		} finally {
			$payload->dispose();
		}

		$verdict = $this->parseVerdict($text);
		return $verdict ?? new WatermarkVerdict(false, '', 'AI: ' . static::TITLE);
	}

	/** Спрашивает модель и возвращает её текстовый ответ. */
	abstract protected function askModel(ImagePayload $payload, string $apiKey): string;

	protected function prompt(): string
	{
		return 'Это фото товара для интернет-магазина. Есть ли на нём watermark, логотип или надпись/URL стороннего сайта, '
			. 'наложенные поверх изображения (не считая текста на самом товаре или упаковке)? '
			. 'Ответь только JSON без пояснений: {"watermark": true или false, "reason": "кратко"}';
	}

	protected function ssl(): SslOptions
	{
		if ($this->config->sslInsecure) {
			return SslOptions::insecure();
		}
		return SslOptions::strict($this->config->caBundlePath);
	}

	protected function requestOptions(array $options): array
	{
		$options['ssl'] = $this->ssl();
		$options['timeout'] = $this->config->timeout;
		if ($this->config->proxy instanceof ProxyOptions) {
			$options['proxy'] = $this->config->proxy;
		}
		return $options;
	}

	protected function httpError(string $operation, Response $response): AiProviderException
	{
		return new AiProviderException(
			static::TITLE . ' ' . $operation . ': HTTP ' . $response->status . ' ' . mb_substr(trim(strip_tags($response->body)), 0, 150)
		);
	}

	protected function baseUrl(string $default): string
	{
		$url = trim($this->config->baseUrl);
		return rtrim($url !== '' ? $url : $default, '/');
	}

	/** @throws AiProviderException модель ответила не JSON */
	private function parseVerdict(string $text): ?WatermarkVerdict
	{
		if (!preg_match('~\{.*\}~s', $text, $m)) {
			throw new AiProviderException(static::TITLE . ': неожиданный ответ: ' . mb_substr(trim($text), 0, 100));
		}
		$data = json_decode($m[0], true);
		if (!is_array($data)) {
			throw new AiProviderException(static::TITLE . ': не удалось разобрать JSON');
		}
		if (empty($data['watermark'])) {
			return null;
		}
		return new WatermarkVerdict(true, (string)($data['reason'] ?? 'обнаружен'), 'AI: ' . static::TITLE);
	}
}
