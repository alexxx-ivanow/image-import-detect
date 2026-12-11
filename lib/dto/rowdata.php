<?php
namespace Abcwww\Imageimport\Dto;

/** Одна строка файла со списком (ID товара | URL). */
final class RowData
{
	/** Порядковый номер строки файла, начиная с 1. */
	public int $sort = 0;
	public string $rawId = '';
	public string $url = '';

	/** ID товара; 0, если в колонке не число. */
	public int $elementId = 0;
	/** Строка корректна: ID больше нуля и адрес начинается с http(s)://. */
	public bool $valid = false;

	/** Максимальный ID элемента: колонка ELEMENT_ID в базе имеет тип INT. */
	private const MAX_ELEMENT_ID = 2147483647;

	public static function fromRaw(int $sort, string $rawId, string $url): self
	{
		$rawId = trim($rawId);
		$url = trim($url);

		$row = new self();
		$row->sort = $sort;
		$row->rawId = $rawId;
		$row->url = $url;
		$row->elementId = ctype_digit($rawId) ? (int)$rawId : 0;
		if ($row->elementId > self::MAX_ELEMENT_ID) {
			$row->elementId = 0;             // слишком большое число товаром быть не может — строка бракованная
		}
		$row->valid = $row->elementId > 0 && (bool)preg_match('~^https?://~i', $url);
		return $row;
	}

	/** @param array $item строка таблицы b_abcwww_imageimport_item */
	public static function fromItem(array $item): self
	{
		return self::fromRaw(
			(int)($item['SORT'] ?? 0),
			(string)($item['ELEMENT_ID'] ?? ''),
			(string)($item['URL'] ?? '')
		);
	}
}
