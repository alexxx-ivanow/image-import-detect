<?php
namespace Abcwww\Imageimport\Service\Ai\Http;

/** Прокси для запросов к AI-провайдеру. На скачивание картинок не влияет. */
final class ProxyOptions
{
	public const TYPE_HTTP = 'http';
	public const TYPE_HTTPS = 'https';
	public const TYPE_SOCKS5 = 'socks5';

	/** @var array<string, string> разрешённые типы прокси => подпись */
	public const TYPES = [
		self::TYPE_HTTP => 'HTTP',
		self::TYPE_HTTPS => 'HTTPS',
		self::TYPE_SOCKS5 => 'SOCKS5',
	];

	private string $type;
	private string $host;
	private int $port;
	private string $user;
	private string $password;

	private function __construct(string $type, string $host, int $port, string $user, string $password)
	{
		$this->type = $type;
		$this->host = $host;
		$this->port = $port;
		$this->user = $user;
		$this->password = $password;
	}

	/** Прокси по значениям настроек. Некорректная комбинация -> null (прокси не используется). */
	public static function fromSettings(string $type, string $host, string $port, string $user, string $password): ?self
	{
		$host = trim($host);
		$portNum = (int)$port;
		if ($host === '' || $portNum < 1 || $portNum > 65535) {
			return null;
		}
		if (!isset(self::TYPES[$type])) {
			$type = self::TYPE_HTTP;
		}
		return new self($type, $host, $portNum, trim($user), $password);
	}

	public function type(): string
	{
		return $this->type;
	}

	public function host(): string
	{
		return $this->host;
	}

	public function port(): int
	{
		return $this->port;
	}

	/** Логин задан? Без него подключение к прокси без аутентификации. */
	public function hasAuth(): bool
	{
		return $this->user !== '';
	}

	/** «логин:пароль» для CURLOPT_PROXYUSERPWD (пароль может быть пустым). */
	public function userPwd(): string
	{
		return $this->user . ':' . $this->password;
	}

	/** «host:port» для сообщений диагностики и журналов. */
	public function address(): string
	{
		return $this->host . ':' . $this->port;
	}
}
