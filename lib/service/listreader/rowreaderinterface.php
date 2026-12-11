<?php
namespace Abcwww\Imageimport\Service\ListReader;

/** Читатель одного формата файла со списком. */
interface RowReaderInterface
{
	/** Подходит ли читатель для файла с таким расширением (в нижнем регистре). */
	public static function supports(string $extension): bool;

	/**
	 * Читает файл построчно, без интерпретации.
	 * @return iterable<array{0:string,1:string}> сырые значения колонок A и B
	 */
	public function read(string $path): iterable;
}
