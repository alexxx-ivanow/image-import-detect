<?php
namespace Abcwww\Imageimport\Repository;

use Abcwww\Imageimport\Service\Exception\ImportException;
use Bitrix\Iblock\ElementPropertyTable;
use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\PropertyTable;
use Bitrix\Main\Loader;

/**
 * Элементы инфоблоков.
 *
 * Чтение — через D7 ORM (ElementTable, PropertyTable, ElementPropertyTable).
 * Запись — через CIBlockElement: ORM для обновления полей элемента и файловых свойств
 * ведёт себя по-разному в разных версиях ядра, а CIBlockElement::Update и
 * SetPropertyValuesEx дополнительно запускают события модуля и индексацию поиска.
 */
final class IblockElementRepository implements ElementRepositoryInterface
{
	public function getIblockId(int $elementId): int
	{
		$this->requireIblock();
		$row = ElementTable::getRow(['filter' => ['ID' => $elementId], 'select' => ['ID', 'IBLOCK_ID']]);
		return $row === null ? 0 : (int)$row['IBLOCK_ID'];
	}

	public function propertyExists(int $iblockId, string $propertyCode): bool
	{
		$this->requireIblock();
		return PropertyTable::getRow([
			'filter' => ['=IBLOCK_ID' => $iblockId, '=CODE' => $propertyCode],
			'select' => ['ID'],
		]) !== null;
	}

	public function isPropertyFilled(int $elementId, int $iblockId, string $propertyCode): bool
	{
		$this->requireIblock();
		if (class_exists(ElementPropertyTable::class)) {
			$property = PropertyTable::getRow([
				'filter' => ['=IBLOCK_ID' => $iblockId, '=CODE' => $propertyCode],
				'select' => ['ID'],
			]);
			if ($property === null) {
				return false;
			}
			return ElementPropertyTable::getCount([
				'=IBLOCK_ELEMENT_ID' => $elementId,
				'=IBLOCK_PROPERTY_ID' => (int)$property['ID'],
			]) > 0;
		}

		foreach ($this->legacyPropertyValues($elementId, $iblockId, $propertyCode) as $value) {
			if ((string)$value !== '') {
				return true;
			}
		}
		return false;
	}

	public function hasMainPicturesFilled(int $elementId, bool $preview, bool $detail): bool
	{
		$this->requireIblock();
		$row = ElementTable::getRow([
			'filter' => ['ID' => $elementId],
			'select' => ['PREVIEW_PICTURE', 'DETAIL_PICTURE'],
		]);
		if ($row === null) {
			return false;
		}
		if ($preview && (int)($row['PREVIEW_PICTURE'] ?? 0) > 0) {
			return true;
		}
		return $detail && (int)($row['DETAIL_PICTURE'] ?? 0) > 0;
	}

	public function appendToProperty(int $elementId, int $iblockId, string $propertyCode, string $file): void
	{
		$this->requireIblock();

		// существующие значения пересылаются под своими ID, иначе SetPropertyValuesEx их удалит
		$values = [];
		foreach ($this->propertyValues($elementId, $iblockId, $propertyCode) as $valueId => $value) {
			if ((string)$value === '') {
				continue;
			}
			$values[$valueId] = ['VALUE' => \CFile::MakeFileArray($value)];
		}

		$new = \CFile::MakeFileArray($file);
		if (!is_array($new)) {
			throw new ImportException('CFile::MakeFileArray вернул ошибку');
		}
		$values['n0'] = ['VALUE' => $new];

		// вызов через объект: метод объявлен static не во всех версиях iblock
		(new \CIBlockElement())->SetPropertyValuesEx($elementId, $iblockId, [$propertyCode => $values]);
	}

	public function setPictures(int $elementId, string $file, bool $preview, bool $detail, bool $onlyEmpty): array
	{
		$this->requireIblock();
		$iblockId = $this->getIblockId($elementId);
		if ($iblockId === 0) {
			throw new ImportException("Элемент $elementId не найден");
		}

		$current = ElementTable::getRow([
			'filter' => ['ID' => $elementId],
			'select' => ['PREVIEW_PICTURE', 'DETAIL_PICTURE'],
		]);
		$hasPreview = (int)($current['PREVIEW_PICTURE'] ?? 0) > 0;
		$hasDetail = (int)($current['DETAIL_PICTURE'] ?? 0) > 0;

		$fields = [];
		$written = ['preview' => false, 'detail' => false];
		if ($preview && !($onlyEmpty && $hasPreview)) {
			$fields['PREVIEW_PICTURE'] = $this->fileArray($file, 'PREVIEW_PICTURE');
			$written['preview'] = true;
		}
		if ($detail && !($onlyEmpty && $hasDetail)) {
			$fields['DETAIL_PICTURE'] = $this->fileArray($file, 'DETAIL_PICTURE');
			$written['detail'] = true;
		}
		if ($fields === []) {
			return $written;                 // все выбранные поля заняты, а перезапись запрещена
		}

		$element = new \CIBlockElement();
		if (!$element->Update($elementId, $fields)) {
			throw new ImportException('CIBlockElement::Update: ' . (string)$element->LAST_ERROR);
		}
		return $written;
	}

	/** @return array<int, string> ID значения свойства => значение (для файлового свойства — ID файла) */
	private function propertyValues(int $elementId, int $iblockId, string $propertyCode): array
	{
		if (class_exists(ElementPropertyTable::class)) {
			$property = PropertyTable::getRow([
				'filter' => ['=IBLOCK_ID' => $iblockId, '=CODE' => $propertyCode],
				'select' => ['ID'],
			]);
			if ($property === null) {
				return [];
			}
			$values = [];
			$rows = ElementPropertyTable::getList([
				'filter' => ['=IBLOCK_ELEMENT_ID' => $elementId, '=IBLOCK_PROPERTY_ID' => (int)$property['ID']],
				'select' => ['ID', 'VALUE'],
			]);
			while ($row = $rows->fetch()) {
				$values[(int)$row['ID']] = (string)$row['VALUE'];
			}
			return $values;
		}
		return $this->legacyPropertyValues($elementId, $iblockId, $propertyCode);
	}

	/** Запасной путь чтения значений свойства для старых ядер без D7-таблицы ElementPropertyTable. */
	private function legacyPropertyValues(int $elementId, int $iblockId, string $propertyCode): array
	{
		$values = [];
		$rows = \CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $propertyCode]);
		while ($property = $rows->Fetch()) {
			$values[(int)$property['PROPERTY_VALUE_ID']] = (string)($property['VALUE'] ?? '');
		}
		return $values;
	}

	/** @return array<string, mixed> массив файла в формате, который принимает CIBlockElement */
	private function fileArray(string $file, string $field): array
	{
		$array = \CFile::MakeFileArray($file);
		if (!is_array($array)) {
			throw new ImportException('CFile::MakeFileArray вернул ошибку (' . $field . ')');
		}
		return $array;
	}

	private function requireIblock(): void
	{
		if (!Loader::includeModule('iblock')) {
			throw new ImportException('Модуль инфоблоков (iblock) не установлен');
		}
	}
}
