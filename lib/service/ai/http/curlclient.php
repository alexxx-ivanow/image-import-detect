<?php
namespace Abcwww\Imageimport\Service\Ai\Http;

/** HTTP-транспорт на curl. */
final class CurlClient implements ClientInterface
{
	/** Одновременные запросы и перенаправления не нужны: каждый вызов — ровно один запрос к заданному адресу. */
	public function request(string $method, string $url, array $options = []): Response
	{
		if (!function_exists('curl_init')) {
			throw HttpClientException::curlNotAvailable();
		}

		$headers = array_values(array_filter(
			(array)($options['headers'] ?? []),
			static fn($header) => is_string($header) && trim($header) !== ''
		));
		$body = null;

		if (array_key_exists('json', $options)) {
			$headers[] = 'Content-Type: application/json';
			$body = (string)json_encode($options['json'], JSON_UNESCAPED_UNICODE);
		} elseif (array_key_exists('form', $options)) {
			$body = [];
			foreach ((array)$options['form'] as $name => $value) {
				if (is_array($value) && isset($value['tmp_name'])) {
					$body[$name] = new \CURLFile($value['tmp_name'], (string)($value['type'] ?? 'application/octet-stream'), (string)($value['name'] ?? 'file'));
				} else {
					$body[$name] = (string)$value;
				}
			}
		} elseif (array_key_exists('body', $options)) {
			$body = (string)$options['body'];
		}

		$curlOptions = [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CUSTOMREQUEST => strtoupper($method),
			CURLOPT_HTTPHEADER => $headers,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => max(1, (int)($options['timeout'] ?? 60)),
			CURLOPT_FOLLOWLOCATION => false,
		];
		if ($body !== null) {
			$curlOptions[CURLOPT_POSTFIELDS] = $body;
		}
		$ssl = $options['ssl'] ?? null;
		if ($ssl instanceof SslOptions && !$ssl->verifyPeer()) {
			$curlOptions[CURLOPT_SSL_VERIFYPEER] = false;
			$curlOptions[CURLOPT_SSL_VERIFYHOST] = 0;
		} elseif ($ssl instanceof SslOptions && $ssl->caBundlePath() !== null) {
			$bundle = $ssl->caBundlePath();
			if (!is_file($bundle) || !is_readable($bundle)) {
				throw HttpClientException::caBundleNotReadable($bundle);
			}
			$curlOptions[CURLOPT_CAINFO] = $bundle;
		}

		$ch = curl_init($url);
		curl_setopt_array($ch, $curlOptions);
		$raw = curl_exec($ch);
		$curlError = (string)curl_error($ch);
		$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($raw === false) {
			throw HttpClientException::transportError($url, $curlError);
		}
		return new Response($status, (string)$raw);
	}
}
