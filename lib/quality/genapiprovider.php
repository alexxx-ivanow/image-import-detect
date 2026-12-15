<?php
namespace Abcwww\Imageimport\Quality;

use Abcwww\Imageimport\Service\Ai\Http\ClientInterface;
use Abcwww\Imageimport\Service\Ai\Http\HttpClientException;
use Abcwww\Imageimport\Service\Ai\Http\ProxyOptions;

/**
 * Провайдер улучшения изображений gen-api.ru (модель real-esrgan, Real-ESRGAN).
 * Синхронный режим (is_sync=true), таймаут 60–120 с, один ретрай при сетевой ошибке или 5xx.
 * Картинка передаётся как data-URI base64; результат — URL готового файла или сам файл в ответе.
 */
final class GenApiProvider implements EnhanceProviderInterface
{
	public const CODE = 'genapi';

	private const BASE_URL = 'https://api.gen-api.ru/api/v1/models/real-esrgan';

	private ClientInterface $http;
	private string $apiKey;
	private EnhanceParams $params;
	private int $timeout;
	private ?ProxyOptions $proxy;

	public function __construct(
		ClientInterface $http,
		string $apiKey,
		EnhanceParams $params,
		int $timeout = 120,
		?ProxyOptions $proxy = null
	) {
		$this->http = $http;
		$this->apiKey = trim($apiKey);
		$this->params = $params;
		$this->timeout = min(120, max(60, $timeout));
		$this->proxy = $proxy;
	}

	public function code(): string
	{
		return self::CODE;
	}

	public function enhance(string $imageBytes): string
	{
		if ($this->apiKey === '') {
			throw new QualityException('GenAPI: не задан API-ключ (настройки модуля, раздел «Качество изображений»)');
		}

		$attempts = 0;
		$lastError = '';
		while ($attempts < 2) {
			$attempts++;
			try {
				$response = $this->http->request('POST', self::BASE_URL, [
					'headers' => [
						'Authorization: Bearer ' . $this->apiKey,
						'Accept: application/json',
					],
					'json' => [
						'image' => 'data:image/jpeg;base64,' . base64_encode($imageBytes),
						'scale' => $this->params->scale,
						'model' => $this->params->model,
						'face' => $this->params->face,
						'is_sync' => true,
					],
					'timeout' => $this->timeout,
					'proxy' => $this->proxy,
				]);
			} catch (HttpClientException $e) {
				$lastError = 'GenAPI: сетевая ошибка (попытка ' . $attempts . '): ' . $e->getMessage();
				continue;
			}

			if ($response->isSuccess()) {
				return $this->extractResult($response);
			}
			$lastError = 'GenAPI: HTTP ' . $response->status . ' (попытка ' . $attempts . '): '
				. $response->bodySummary();
			// 4xx — повторять бессмысленно (ключ/запрос неверны), ретрай только для 5xx иTransport-ошибок
			if ($response->status < 500) {
				break;
			}
		}
		throw new QualityException($lastError !== '' ? $lastError : 'GenAPI: неизвестная ошибка');
	}

	/** Достаёт улучшенную картинку из ответа: строка-URL → скачивание, data-URI/base64 → декодирование. */
	private function extractResult($response): string
	{
		$json = $response->json();
		$result = $json['result'] ?? null;
		if (is_array($result)) {
			$result = $result[0] ?? null;
		}
		if (!is_string($result) || $result === '') {
			throw new QualityException('GenAPI: пустой результат в ответе (HTTP ' . $response->status . ')');
		}

		if (preg_match('~^https?://~i', $result)) {
			$file = $this->http->request('GET', $result, ['timeout' => $this->timeout, 'proxy' => $this->proxy]);
			if (!$file->isSuccess()) {
				throw new QualityException('GenAPI: не удалось скачать результат, HTTP ' . $file->status);
			}
			return $file->body();
		}
		if (preg_match('~^data:[^,]+;base64,(.+)$~s', $result, $m)) {
			return (string)base64_decode($m[1], true);
		}
		$decoded = base64_decode($result, true);
		if ($decoded !== false && $decoded !== '') {
			return $decoded;
		}
		throw new QualityException('GenAPI: нераспознанный формат результата');
	}
}
