<?php
namespace Abcwww\Imageimport\Dto;

/** Заключение детектора водяных знаков. */
final class WatermarkVerdict
{
	public bool $found;
	public string $reason;
	/** Кто нашёл: «OCR» или «AI: GigaChat». */
	public string $source;

	public function __construct(bool $found, string $reason, string $source)
	{
		$this->found = $found;
		$this->reason = $reason;
		$this->source = $source;
	}
}
