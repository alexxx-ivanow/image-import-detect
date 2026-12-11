<?php
namespace Abcwww\Imageimport\Service\Ai;

/** Anthropic Claude (Messages API): картинка передаётся блоком base64. */
final class AnthropicProvider extends BaseAiProvider
{
	public const ID = AiProviderFactory::ANTHROPIC;
	public const TITLE = 'Anthropic Claude';

	private const DEFAULT_BASE_URL = 'https://api.anthropic.com/v1';
	private const API_VERSION = '2023-06-01';

	protected function askModel(ImagePayload $payload, string $apiKey): string
	{
		$response = $this->client->request('POST', $this->baseUrl(self::DEFAULT_BASE_URL) . '/messages', $this->requestOptions([
			'headers' => ['x-api-key: ' . $apiKey, 'anthropic-version: ' . self::API_VERSION, 'Accept: application/json'],
			'json' => [
				'model' => $this->config->model,
				'max_tokens' => 200,
				'temperature' => 0.1,
				'messages' => [[
					'role' => 'user',
					'content' => [
						['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $payload->mime(), 'data' => $payload->base64()]],
						['type' => 'text', 'text' => $this->prompt()],
					],
				]],
			],
		]));

		if (!$response->isSuccess()) {
			throw $this->httpError('messages', $response);
		}

		// ответ — список блоков; собираем текстовые
		$text = '';
		foreach ((array)($response->json()['content'] ?? []) as $block) {
			if (is_array($block) && ($block['type'] ?? '') === 'text') {
				$text .= (string)($block['text'] ?? '');
			}
		}
		return $text;
	}
}
