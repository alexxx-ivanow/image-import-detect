<?php
namespace Abcwww\Imageimport\Service\Ai\Http;

/** Как проверять SSL-сертификат сервера AI-провайдера. */
final class SslOptions
{
	private bool $verifyPeer;
	private ?string $caBundlePath;

	private function __construct(bool $verifyPeer, ?string $caBundlePath)
	{
		$this->verifyPeer = $verifyPeer;
		$this->caBundlePath = $caBundlePath;
	}

	/**
	 * Обычная проверка. Если задан $caBundlePath — цепочка доверия берётся из этого файла
	 * (для GigaChat — сертификаты НУЦ Минцифры, которых нет в системном хранилище).
	 */
	public static function strict(?string $caBundlePath = null): self
	{
		return new self(true, $caBundlePath !== null && $caBundlePath !== '' ? $caBundlePath : null);
	}

	/** Аварийный режим: проверка отключена. Только на время починки сертификата. */
	public static function insecure(): self
	{
		return new self(false, null);
	}

	public function verifyPeer(): bool
	{
		return $this->verifyPeer;
	}

	public function caBundlePath(): ?string
	{
		return $this->caBundlePath;
	}
}
