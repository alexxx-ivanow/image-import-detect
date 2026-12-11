<?php
namespace Abcwww\Imageimport\Dto;

/** Результат обработки одной строки файла. */
final class RowResult
{
	public const OK = 'OK';
	public const REJECTED = 'REJECTED';
	public const SKIP = 'SKIP';
	public const ERROR = 'ERROR';

	public string $status = self::ERROR;
	public string $reason = '';
	/** Относительный путь обработанной картинки или null. */
	public ?string $file = null;

	private function __construct(string $status, string $reason, ?string $file = null)
	{
		$this->status = $status;
		$this->reason = $reason;
		$this->file = $file;
	}

	public static function ok(string $reason, ?string $file = null): self
	{
		return new self(self::OK, $reason, $file);
	}

	public static function rejected(string $reason): self
	{
		return new self(self::REJECTED, $reason);
	}

	public static function skip(string $reason): self
	{
		return new self(self::SKIP, $reason);
	}

	public static function error(string $reason): self
	{
		return new self(self::ERROR, $reason);
	}

	/** @return array{itemId:int,id:int,url:string,status:string,reason:string} */
	public function toArray(int $itemId, int $elementId, string $url): array
	{
		return ['itemId' => $itemId, 'id' => $elementId, 'url' => $url, 'status' => $this->status, 'reason' => $this->reason];
	}
}
