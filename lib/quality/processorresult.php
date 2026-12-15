<?php
namespace Abcwww\Imageimport\Quality;

/**
 * Результат обработки одной картинки Processor'ом — для вызывающего кода и журнала.
 * Статусы: ok / fixed / enhanced / enhance_failed / rejected / skipped_marked / error.
 */
final class ProcessorResult
{
	public const STATUS_OK = 'ok';
	public const STATUS_FIXED = 'fixed';
	public const STATUS_ENHANCED = 'enhanced';
	public const STATUS_ENHANCE_FAILED = 'enhance_failed';
	public const STATUS_REJECTED = 'rejected';
	public const STATUS_SKIPPED_MARKED = 'skipped_marked';
	public const STATUS_ERROR = 'error';

	public string $status = self::STATUS_OK;
	/** @var array{zone:string,problems:string[]} */
	public array $verdictBefore = ['zone' => QualityVerdict::OK, 'problems' => []];
	/** @var array{zone:string,problems:string[]}|null зона после обработки (null — детект не повторялся) */
	public ?array $verdictAfter = null;
	// none / fix_local / enhance / skip
	public string $method = 'none';
	public string $provider = '';
	/** Относительный путь сохранённого оригинала (для отката). */
	public string $originalPath = '';
	/** @var array<string,mixed> метрики до */
	public array $metricsBefore = [];
	/** @var array<string,mixed> метрики после */
	public array $metricsAfter = [];
	/** @var array<string,bool> принятые/отклонённые шаги коррекции: «операция» => принята */
	public array $steps = [];
	public string $message = '';
	public int $fileId = 0;
	public string $path = '';

	/** @return array<string,mixed> вид для JSON-ответов */
	public function toArray(): array
	{
		return [
			'status' => $this->status,
			'verdict_before' => $this->verdictBefore,
			'verdict_after' => $this->verdictAfter,
			'method' => $this->method,
			'provider' => $this->provider,
			'original_path' => $this->originalPath,
			'metrics_before' => $this->metricsBefore,
			'metrics_after' => $this->metricsAfter,
			'steps' => $this->steps,
			'message' => $this->message,
			'file_id' => $this->fileId,
			'path' => $this->path,
		];
	}
}
