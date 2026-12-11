<?php
namespace Abcwww\Imageimport\Dto;

/** Результат обработки одной порции строк. */
final class BatchResult
{
	/** @var array<int, array{id:int,url:string,status:string,reason:string}> строки этой порции */
	public array $rows = [];

	/** Сколько строк сессии уже обработано (все статусы, кроме ожидающих). */
	public int $processed = 0;
	public int $total = 0;
	public bool $done = false;

	/** @var array{ok:int,rejected:int,error:int,skip:int,pending:int,processing:int} */
	public array $stat = ['ok' => 0, 'rejected' => 0, 'error' => 0, 'skip' => 0, 'pending' => 0, 'processing' => 0];

	/** @return array{processed:int,total:int,done:bool,rows:array,stat:array} */
	public function toArray(): array
	{
		return [
			'processed' => $this->processed,
			'total' => $this->total,
			'done' => $this->done,
			'rows' => $this->rows,
			'stat' => $this->stat,
		];
	}
}
