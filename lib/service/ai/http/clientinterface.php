<?php
namespace Abcwww\Imageimport\Service\Ai\Http;

use Abcwww\Imageimport\Service\Ai\AiProviderException;

/** HTTP-транспорт AI-провайдеров. В тестах заменяется заглушкой. */
interface ClientInterface
{
	/**
	 * Ключи $options:
	 *   - headers  string[]        строки заголовков «Name: value»;
	 *   - json     array           тело JSON (Content-Type ставится автоматически);
	 *   - form     array           multipart-форма; файл — массив ['tmp_name' => путь, 'type' => mime, 'name' => имя];
	 *   - body     string          готовое тело запроса;
	 *   - timeout  int             таймаут запроса, секунд;
	 *   - ssl      SslOptions|null проверка сертификата сервера.
	 *
	 * @throws AiProviderException ошибка транспорта (нет связи, сертификат, таймаут)
	 */
	public function request(string $method, string $url, array $options = []): Response;
}
