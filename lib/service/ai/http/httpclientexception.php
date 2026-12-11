<?php
namespace Abcwww\Imageimport\Service\Ai\Http;

use Abcwww\Imageimport\Service\Ai\AiProviderException;

/** Ошибка транспорта на пути к AI-провайдеру. Сообщения про сертификат содержат подсказку, что делать. */
final class HttpClientException extends AiProviderException
{
	public static function transportError(string $url, string $curlError): self
	{
		$host = (string)parse_url($url, PHP_URL_HOST);
		$message = 'Ошибка соединения с ' . ($host !== '' ? $host : $url) . ': '
			. ($curlError !== '' ? $curlError : 'сервер не ответил');

		if ($curlError !== '' && preg_match('~cert|ssl~i', $curlError)) {
			$message .= ' — проблема с SSL-сертификатом. Проверьте файл сертификата, его срок действия и доступность '
				. 'для PHP (open_basedir). Временно можно включить галку «Отключить проверку SSL» на странице импорта.';
		}
		return new self($message);
	}

	public static function caBundleNotReadable(string $path): self
	{
		return new self(
			'Файл сертификата недоступен для PHP: ' . $path . '. '
			. 'Проверьте путь и ограничение open_basedir либо укажите другой файл в настройках модуля.'
		);
	}

	public static function curlNotAvailable(): self
	{
		return new self('Нужно расширение PHP: curl');
	}
}
