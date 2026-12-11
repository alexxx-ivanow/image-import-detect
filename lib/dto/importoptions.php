<?php
namespace Abcwww\Imageimport\Dto;

/**
 * Опции одного запуска импорта. Хранятся в сессии как JSON, поэтому все поля скалярные.
 */
final class ImportOptions
{
	/** Пробный прогон: проверки выполняются, в товары ничего не пишется. */
	public bool $dryRun = true;

	public bool $toPreview = true;
	public bool $toDetail = true;
	/** Записывать картинку в множественное свойство (например MORE_PHOTO). */
	public bool $toProperty = false;
	public string $propertyCode = 'MORE_PHOTO';

	/** Свойство уже заполнено — товар пропускается целиком. */
	public bool $skipPropertyFilled = false;
	/** Хоть одно из выбранных полей PREVIEW/DETAIL заполнено — товар пропускается целиком. */
	public bool $skipMainFilled = false;
	/** Записывать в PREVIEW/DETAIL только пустые поля. */
	public bool $mainOnlyEmpty = false;

	public bool $aiCheck = false;
	/** Аварийное отключение проверки SSL для AI-провайдера (только на этот запуск). */
	public bool $sslInsecure = false;

	/** Минимальная ширина картинки, px. */
	public int $minWidth = 800;

	private const FLAGS = [
		'dryRun', 'toPreview', 'toDetail', 'toProperty', 'skipPropertyFilled',
		'skipMainFilled', 'mainOnlyEmpty', 'aiCheck', 'sslInsecure',
	];

	public static function fromArray(array $data): self
	{
		$o = new self();
		foreach (self::FLAGS as $flag) {
			if (array_key_exists($flag, $data)) {
				$o->{$flag} = self::toBool($data[$flag]);
			}
		}
		if (isset($data['propertyCode'])) {
			$o->propertyCode = trim((string)$data['propertyCode']);
		}
		if ($o->propertyCode === '') {
			$o->propertyCode = 'MORE_PHOTO';
		}
		if (isset($data['minWidth'])) {
			$o->minWidth = max(1, (int)$data['minWidth']);
		}
		return $o;
	}

	/** @return array<string, mixed> */
	public function toArray(): array
	{
		return get_object_vars($this);
	}

	public function toJson(): string
	{
		return (string)json_encode($this->toArray(), JSON_UNESCAPED_UNICODE);
	}

	public function hasDestination(): bool
	{
		return $this->toPreview || $this->toDetail || $this->toProperty;
	}

	public function wantsMainPictures(): bool
	{
		return $this->toPreview || $this->toDetail;
	}

	/** Краткое описание режима для списка сессий. */
	public function summary(): string
	{
		$parts = [];
		if ($this->toPreview) {
			$parts[] = 'PREVIEW';
		}
		if ($this->toDetail) {
			$parts[] = 'DETAIL';
		}
		if ($this->toProperty) {
			$parts[] = 'свойство ' . $this->propertyCode;
		}
		$target = $parts === [] ? 'ничего не записывается' : implode(' + ', $parts);
		return ($this->dryRun ? 'Проверка (dry-run)' : 'Запись') . ': ' . $target;
	}

	/**
	 * Флаг из формы: чекбоксы приходят строками «1»/«0» (у каждого есть скрытое поле с нулём),
	 * из JSON — настоящими bool.
	 * @param mixed $value
	 */
	private static function toBool($value): bool
	{
		if (is_bool($value)) {
			return $value;
		}
		if (is_string($value)) {
			return !in_array(strtolower(trim($value)), ['', '0', 'false', 'off', 'no', 'n'], true);
		}
		return (bool)$value;
	}
}
