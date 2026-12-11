<?php
namespace Abcwww\Imageimport\Service\Ai;

/**
 * Любой API в формате OpenAI Chat Completions с поддержкой картинок:
 * OpenAI, VseGPT, OpenRouter, ProxyAPI и другие шлюзы — адрес задаётся в настройках.
 */
final class OpenAiCompatibleProvider extends BaseAiProvider
{
	public const ID = AiProviderFactory::OPENAI;
	public const TITLE = 'OpenAI';

	private const DEFAULT_BASE_URL = 'https://api.openai.com/v1';

	protected function askModel(ImagePayload $payload, string $apiKey): string
	{
		$response = $this->client->request('POST', $this->baseUrl(self::DEFAULT_BASE_URL) . '/chat/completions', $this->requestOptions([
			'headers' => ['Authorization: Bearer ' . $apiKey, 'Accept: application/json'],
			'json' => [
				'model' => $this->config->model,
				'temperature' => 0.1,
				'max_tokens' => 200,
				'messages' => [[
					'role' => 'user',
					'content' => [
						['type' => 'text', 'text' => $this->prompt()],
						['type' => 'image_url', 'image_url' => ['url' => 'data:' . $payload->mime() . ';base64,' . $payload->base64()]],
					],
				]],
			],
		]));

		if (!$response->isSuccess()) {
			throw $this->httpError('chat/completions', $response);
		}
		return (string)($response->json()['choices'][0]['message']['content'] ?? '');
	}
}
