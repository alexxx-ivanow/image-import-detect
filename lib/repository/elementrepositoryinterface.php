<?php
namespace Abcwww\Imageimport\Repository;

/** Доступ к элементам инфоблоков, который нужен импорту картинок. */
interface ElementRepositoryInterface
{
	/** ID инфоблока элемента или 0, если элемент не найден. */
	public function getIblockId(int $elementId): int;

	/** Существует ли свойство с таким кодом в инфоблоке элемента. */
	public function propertyExists(int $iblockId, string $propertyCode): bool;

	/** Есть ли у элемента хотя бы одно значение свойства. */
	public function isPropertyFilled(int $elementId, int $iblockId, string $propertyCode): bool;

	/** Заполнено ли хоть одно из выбранных полей PREVIEW_PICTURE / DETAIL_PICTURE. */
	public function hasMainPicturesFilled(int $elementId, bool $preview, bool $detail): bool;

	/**
	 * Добавляет файл к существующим значениям множественного свойства.
	 * @param string $file абсолютный путь картинки
	 */
	public function appendToProperty(int $elementId, int $iblockId, string $propertyCode, string $file): void;

	/**
	 * Записывает картинку в PREVIEW_PICTURE и/или DETAIL_PICTURE.
	 * При $onlyEmpty заполненные поля не трогаются.
	 * @return array{preview:bool,detail:bool} записано ли в каждое поле
	 */
	public function setPictures(int $elementId, string $file, bool $preview, bool $detail, bool $onlyEmpty): array;
}
