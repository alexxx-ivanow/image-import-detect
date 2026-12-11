<?php
namespace Abcwww\Imageimport\Service\Image;

use Abcwww\Imageimport\Dto\ImageSettings;
use Abcwww\Imageimport\Service\Exception\DownloadException;

/** Скачивает картинку по ссылке с ограничениями по размеру, протоколу и времени. */
final class Downloader
{
	private ImageSettings $settings;

	public function __construct(ImageSettings $settings)
	{
		$this->settings = $settings;
	}

	/** @throws DownloadException */
	public function download(string $url): string
	{
		$buf = '';
		$maxBytes = $this->settings->maxBytes;
		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			// числовые варианты работают на любой libcurl; строковые *_PROTOCOLS_STR есть только с libcurl 7.85
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => $this->settings->downloadTimeout,
			CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; ImageImporter/2.0)',
			CURLOPT_WRITEFUNCTION => static function ($ch, $chunk) use (&$buf, $maxBytes) {
				$buf .= $chunk;
				return strlen($buf) > $maxBytes ? 0 : strlen($chunk);   // 0 = прервать передачу
			},
		]);
		$ok = curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$err = (string)curl_error($ch);
		curl_close($ch);

		if (!$ok) {
			if (strlen($buf) > $maxBytes) {
				throw new DownloadException('Файл больше лимита ' . round($maxBytes / 1048576) . ' МБ');
			}
			throw new DownloadException('Ошибка загрузки: ' . ($err !== '' ? $err : 'соединение прервано'));
		}
		if ($code !== 200) {
			throw new DownloadException("HTTP $code");
		}
		if ($buf === '') {
			throw new DownloadException('Пустой ответ');
		}
		return $buf;
	}
}
