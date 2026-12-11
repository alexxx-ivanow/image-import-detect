<?php
namespace Abcwww\Imageimport\Service\Ai\Http;

/** Ответ HTTP-сервера: статус и тело. Заголовки не нужны — провайдеры работают только с телом. */
final class Response
{
	public int $status;
	public string $body;

	public function __construct(int $status, string $body)
	{
		$this->status = $status;
		$this->body = $body;
	}

	public function isSuccess(): bool
	{
		return $this->status >= 200 && $this->status < 300;
	}

	/** Тело как массив; пустой массив, если это не JSON. */
	public function json(): array
	{
		$decoded = json_decode($this->body, true);
		return is_array($decoded) ? $decoded : [];
	}

	/** Первые символы тела без HTML-тегов — для текста ошибки. */
	public function bodySummary(): string
	{
		return mb_substr(trim((string)strip_tags($this->body)), 0, 150);
	}
}
