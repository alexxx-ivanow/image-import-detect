<?php
namespace Abcwww\Imageimport\Quality;

/**
 * Вердикт конвейера качества: зона + список проблемных метрик.
 * Зоны по ТЗ: ok / fix_local / enhance / rejected.
 */
final class QualityVerdict
{
	public const OK = 'ok';
	public const FIX_LOCAL = 'fix_local';
	public const ENHANCE = 'enhance';
	public const REJECTED = 'rejected';

	/** @var array<string, string> зоны в порядке ухудшения — «худшая» зона определяет итог */
	public const ORDER = [self::OK => 0, self::FIX_LOCAL => 1, self::ENHANCE => 2, self::REJECTED => 3];

	public string $zone = self::OK;
	/** @var string[] коды метрик вне зоны ok: sharpness, noise, exposure, contrast, width */
	public array $problems = [];

	public function __construct(string $zone, array $problems = [])
	{
		$this->zone = $zone;
		$this->problems = $problems;
	}

	/** Итоговая зона — «худшая» из переданных. @param string[] $zones */
	public static function worst(array $zones): string
	{
		$worst = self::OK;
		foreach ($zones as $zone) {
			if ((self::ORDER[$zone] ?? 0) > (self::ORDER[$worst] ?? 0)) {
				$worst = $zone;
			}
		}
		return $worst;
	}

	/** @return array{zone:string,problems:string[]} */
	public function toArray(): array
	{
		return ['zone' => $this->zone, 'problems' => $this->problems];
	}
}
