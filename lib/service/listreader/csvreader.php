<?php
namespace Abcwww\Imageimport\Service\ListReader;

use Abcwww\Imageimport\Service\Exception\ValidationException;

/** Чтение csv с разделителем «;» или «,» — какой чаще встречается в первой строке. */
final class CsvReader implements RowReaderInterface
{
	private const BOM = "\xEF\xBB\xBF";

	public static function supports(string $extension): bool
	{
		return $extension === 'csv';
	}

	public function read(string $path): iterable
	{
		$handle = @fopen($path, 'rb');
		if ($handle === false) {
			throw new ValidationException('Не удалось открыть csv');
		}
		try {
			$firstLine = (string)fgets($handle);
			rewind($handle);
			if (strncmp($firstLine, self::BOM, strlen(self::BOM)) === 0) {
				fread($handle, strlen(self::BOM));
			}
			$separator = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
			while (($line = fgetcsv($handle, 0, $separator, '"', '')) !== false) {
				yield [trim((string)($line[0] ?? '')), trim((string)($line[1] ?? ''))];
			}
		} finally {
			fclose($handle);
		}
	}
}
