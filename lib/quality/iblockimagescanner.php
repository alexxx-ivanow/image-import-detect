<?php
namespace Abcwww\Imageimport\Quality;

use Bitrix\Iblock\ElementPropertyTable;
use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\PropertyTable;
use Bitrix\Iblock\SectionTable;

/**
 * Обходчик изображений инфоблока: элементы (детальная, анонс, свойства типа «файл»)
 * и разделы (PICTURE, DESCRIPTION_PICTURE). Только чтение — на входе критерии выборки,
 * на выходе плоский список картинок для конвейера.
 */
final class IblockImageScanner
{
	public const SECTION_PICTURE = 'PICTURE';
	public const SECTION_DETAIL_PICTURE = 'DETAIL_PICTURE';

	/** ORM-классы инфоблоков доступны только после подключения модуля iblock. */
	private static function requireIblockModule(): void
	{
		if (!\Bitrix\Main\Loader::includeModule('iblock')) {
			throw new QualityException('Модуль «Информационные блоки» не установлен');
		}
	}

	/** Одна картинка в выборке. */
	public int $elementId;
	public int $sectionId;
	/** Название элемента/раздела для таблицы отчёта. */
	public string $title;
	/** Подпись поля: DETAIL_PICTURE / PREVIEW_PICTURE / MORE_PHOTO / PICTURE / DETAIL_PICTURE (раздел). */
	public string $field;
	/** CFile-ID картинки. */
	public int $fileId;

	public function __construct(int $fileId, string $field, string $title, int $elementId = 0, int $sectionId = 0)
	{
		$this->fileId = $fileId;
		$this->field = $field;
		$this->title = $title;
		$this->elementId = $elementId;
		$this->sectionId = $sectionId;
	}

	/**
	 * Список свойств типа «файл» инфоблока (одиночных и множественных).
	 * @return array<int, array{ID:int,CODE:string,NAME:string,MULTIPLE:string}>
	 */
	public static function fileProperties(int $iblockId): array
	{
		self::requireIblockModule();
		$rows = PropertyTable::getList([
			'filter' => ['=IBLOCK_ID' => $iblockId, '=PROPERTY_TYPE' => 'F', '=ACTIVE' => 'Y'],
			'select' => ['ID', 'CODE', 'NAME', 'MULTIPLE'],
			'order' => ['SORT' => 'ASC'],
		])->fetchAll();
		$result = [];
		foreach ($rows as $row) {
			$code = (string)$row['CODE'];
			if ($code === '') {
				continue; // без кода поле в UI адресовать нечем
			}
			$result[] = [
				'ID' => (int)$row['ID'],
				'CODE' => $code,
				'NAME' => (string)$row['NAME'],
				'MULTIPLE' => (string)$row['MULTIPLE'],
			];
		}
		return $result;
	}

	/**
	 * Картинки элементов: детальная, анонс и выбранные файловые свойства.
	 * @param string[] $propertyCodes коды свойств типа «файл»
	 * @param int $limit максимум картинок в выборке
	 * @param int $elementId ограничение одним элементом (0 — все)
	 * @return self[]
	 */
	public static function elementImages(int $iblockId, array $propertyCodes, int $limit, int $elementId = 0): array
	{
		self::requireIblockModule();
		$result = [];
		$filter = ['=IBLOCK_ID' => $iblockId];
		if ($elementId > 0) {
			$filter['=ID'] = $elementId;
		}
		$elements = ElementTable::getList([
			'filter' => $filter,
			'select' => ['ID', 'NAME', 'PREVIEW_PICTURE', 'DETAIL_PICTURE'],
			'order' => ['ID' => 'ASC'],
			'limit' => max(1, $limit),
		]);
		while ($element = $elements->fetch()) {
			$elementId = (int)$element['ID'];
			$title = (string)$element['NAME'];
			foreach (['DETAIL_PICTURE', 'PREVIEW_PICTURE'] as $field) {
				$fileId = (int)($element[$field] ?? 0);
				if ($fileId > 0) {
					$result[] = new self($fileId, $field, $title, $elementId);
				}
			}
		}

		// файловые свойства отдельным запросом: ElementTable поля свойств не отдаёт
		if ($propertyCodes !== []) {
			$properties = [];
			foreach (self::fileProperties($iblockId) as $property) {
				if (in_array($property['CODE'], $propertyCodes, true)) {
					$properties[(int)$property['ID']] = $property['CODE'];
				}
			}
			if ($properties !== []) {
				// ID свойств уникальны по всем инфоблокам, поэтому фильтра по свойствам достаточно
				$values = ElementPropertyTable::getList([
					'filter' => [
						'@IBLOCK_PROPERTY_ID' => array_keys($properties),
					],
					'select' => ['IBLOCK_ELEMENT_ID', 'IBLOCK_PROPERTY_ID', 'VALUE'],
					'order' => ['IBLOCK_ELEMENT_ID' => 'ASC'],
					'limit' => max(1, $limit * 5), // множественные свойства: запас по строкам
				]);
				while ($row = $values->fetch()) {
					$fileId = (int)$row['VALUE'];
					if ($fileId <= 0) {
						continue;
					}
					$elementId = (int)$row['IBLOCK_ELEMENT_ID'];
					$code = $properties[(int)$row['IBLOCK_PROPERTY_ID']];
					$result[] = new self($fileId, $code, self::elementTitle($iblockId, $elementId), $elementId);
				}
			}
		}

		if ($limit > 0 && count($result) > $limit) {
			$result = array_slice($result, 0, $limit);
		}
		return $result;
	}

	/**
	 * Картинки разделов: PICTURE и DESCRIPTION_PICTURE (штатные поля; UF_* не обходятся).
	 * @return self[]
	 */
	public static function sectionImages(int $iblockId, int $limit): array
	{
		self::requireIblockModule();
		$result = [];
		$sections = SectionTable::getList([
			'filter' => ['=IBLOCK_ID' => $iblockId],
			'select' => ['ID', 'NAME', 'PICTURE', 'DETAIL_PICTURE'],
			'order' => ['ID' => 'ASC'],
			'limit' => max(1, $limit),
		]);
		while ($section = $sections->fetch()) {
			$sectionId = (int)$section['ID'];
			$title = (string)$section['NAME'];
			foreach ([self::SECTION_PICTURE, self::SECTION_DETAIL_PICTURE] as $field) {
				$fileId = (int)($section[$field] ?? 0);
				if ($fileId > 0) {
					$result[] = new self($fileId, $field, $title, 0, $sectionId);
				}
			}
		}
		return $result;
	}

	/** @return array<int, array{ID:int,NAME:string}> инфоблоки с количеством картинок (для селекта страницы) */
	public static function iblockList(): array
	{
		if (!\Bitrix\Main\Loader::includeModule('iblock')) {
			return [];
		}
		$by = 'SORT';
		$order = 'ASC';
		$result = [];
		$iblocks = \CIBlock::GetList([$by, $order], ['CHECK_PERMISSIONS' => 'N']);
		while ($iblock = $iblocks->Fetch()) {
			$result[] = ['ID' => (int)$iblock['ID'], 'NAME' => (string)$iblock['NAME']];
		}
		return $result;
	}

	private static function elementTitle(int $iblockId, int $elementId): string
	{
		$row = ElementTable::getRow(['filter' => ['=ID' => $elementId, '=IBLOCK_ID' => $iblockId], 'select' => ['NAME']]);
		return $row === null ? ('#' . $elementId) : (string)$row['NAME'];
	}
}
