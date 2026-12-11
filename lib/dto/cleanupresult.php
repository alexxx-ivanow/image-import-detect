<?php
namespace Abcwww\Imageimport\Dto;

/** Итог очистки каталога хранения. */
final class CleanupResult
{
	public int $deleted = 0;
	public int $freedBytes = 0;

	public function toArray(): array
	{
		return ['deleted' => $this->deleted, 'freedMb' => round($this->freedBytes / 1048576, 1)];
	}
}
