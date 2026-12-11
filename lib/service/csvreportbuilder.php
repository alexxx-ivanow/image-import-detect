<?php
namespace Abcwww\Imageimport\Service;

/** CSV-отчёт по строкам сессии: ID;URL;STATUS;REASON. */
final class CsvReportBuilder
{
	public const DELIMITER = ';';
	public const HEADER = ['ID', 'URL', 'STATUS', 'REASON'];

	/** Маркер UTF-8 в начале файла, чтобы Excel на Windows сразу показывал кириллицу. */
	public const BOM = "\xEF\xBB\xBF";

	/**
	 * @param iterable<array{ELEMENT_ID:mixed,URL:mixed,STATUS:mixed,REASON:mixed}> $rows
	 */
	public function build(iterable $rows): string
	{
		$stream = fopen('php://temp', 'w+b');
		if ($stream === false) {
			throw new \RuntimeException('Не удалось создать CSV-отчёт');
		}
		try {
			fwrite($stream, self::BOM);
			fputcsv($stream, self::HEADER, self::DELIMITER, '"', '');
			foreach ($rows as $row) {
				fputcsv($stream, [
					(string)($row['ELEMENT_ID'] ?? ''),
					(string)($row['URL'] ?? ''),
					(string)($row['STATUS'] ?? ''),
					(string)($row['REASON'] ?? ''),
				], self::DELIMITER, '"', '');
			}
			rewind($stream);
			return (string)stream_get_contents($stream);
		} finally {
			fclose($stream);
		}
	}
}
