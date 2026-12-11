<?php
namespace Abcwww\Imageimport\Service\Ai;

use Abcwww\Imageimport\Service\Ai\AiProviderException;
use Abcwww\Imageimport\Service\Ai\Http\Response;

/** GigaChat (Сбер): OAuth-токен, загрузка файла, вопрос с вложением, удаление файла. */
final class GigaChatProvider extends BaseAiProvider
{
	public const ID = AiProviderFactory::GIGACHAT;
	public const TITLE = 'GigaChat';

	private const DEFAULT_AUTH_URL = 'https://ngw.devices.sberbank.ru:9443/api/v2/oauth';
	private const DEFAULT_API_URL = 'https://gigachat.devices.sberbank.ru/api/v1';
	private const DEFAULT_SCOPE = 'GIGACHAT_API_PERS';

	/** Токен живёт около 30 минут — держим его в памяти до конца запроса. */
	private static ?string $token = null;
	private static int $tokenExpiresAt = 0;

	protected function askModel(ImagePayload $payload, string $apiKey): string
	{
		$fileId = null;
		try {
			// 1) загружаем файл
			$upload = $this->apiRequest('POST', '/files', [
				'form' => [
					'file' => ['tmp_name' => $payload->path(), 'type' => $payload->mime(), 'name' => 'image.jpg'],
					'purpose' => 'general',
				],
			]);
			$fileId = (string)($upload['id'] ?? '');
			if ($fileId === '') {
				throw new AiProviderException('GigaChat: файл не загружен');
			}

			// 2) спрашиваем модель
			$answer = $this->apiRequest('POST', '/chat/completions', [
				'json' => [
					'model' => $this->config->model,
					'temperature' => 0.1,
					'max_tokens' => 200,
					'messages' => [[
						'role' => 'user',
						'content' => $this->prompt(),
						'attachments' => [$fileId],
					]],
				],
			]);
		} finally {
			// 3) удаляем файл; неудача удаления не должна скрывать результат проверки
			if ($fileId !== null && $fileId !== '') {
				try {
					$this->apiRequest('POST', '/files/' . rawurlencode($fileId) . '/delete', ['body' => '{}']);
				} catch (\Throwable $e) {
					// вспомогательная операция
				}
			}
		}

		return (string)($answer['choices'][0]['message']['content'] ?? '');
	}

	/** Сбрасывает закэшированный токен (используется тестами). */
	public static function resetToken(): void
	{
		self::$token = null;
		self::$tokenExpiresAt = 0;
	}

	/** @return array ответ API */
	private function apiRequest(string $method, string $endpoint, array $options): array
	{
		$options['headers'] = array_merge(
			['Accept: application/json', 'Authorization: Bearer ' . $this->token($this->config->apiKey)],
			(array)($options['headers'] ?? [])
		);
		$response = $this->client->request($method, $this->baseUrl(self::DEFAULT_API_URL) . $endpoint, $this->requestOptions($options));
		if (!$response->isSuccess()) {
			throw $this->httpError($endpoint, $response);
		}
		return $response->json();
	}

	/** @throws AiProviderException */
	private function token(string $apiKey): string
	{
		if (self::$token !== null && time() < self::$tokenExpiresAt - 60) {
			return self::$token;
		}

		$authUrl = (string)($this->config->extra['auth_url'] ?? '');
		$scope = (string)($this->config->extra['scope'] ?? '');
		$response = $this->client->request('POST', $authUrl !== '' ? $authUrl : self::DEFAULT_AUTH_URL, $this->requestOptions([
			'headers' => [
				'Content-Type: application/x-www-form-urlencoded',
				'Accept: application/json',
				'RqUID: ' . self::uuid4(),
				'Authorization: Basic ' . $apiKey,
			],
			'body' => http_build_query(['scope' => $scope !== '' ? $scope : self::DEFAULT_SCOPE]),
		]));

		$data = $response->json();
		if (!$response->isSuccess() || empty($data['access_token'])) {
			$message = 'GigaChat OAuth: HTTP ' . $response->status . ' ' . $response->bodySummary();
			if (!empty($data['message'])) {
				$message .= ' — ' . (string)$data['message'];
			}
			throw new AiProviderException($message);
		}

		self::$token = (string)$data['access_token'];
		self::$tokenExpiresAt = isset($data['expires_at']) ? (int)($data['expires_at'] / 1000) : time() + 1500;
		return self::$token;
	}

	private static function uuid4(): string
	{
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}
}
