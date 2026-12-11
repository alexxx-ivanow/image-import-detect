<?php
namespace Abcwww\Imageimport\Service\ListReader;

use Abcwww\Imageimport\Dto\RowData;
use Abcwww\Imageimport\Service\Exception\ValidationException;

/** Разбор файла со списком в строки: подбирает читатель по расширению, снимает заголовок, отбрасывает пустые строки. */
final class ListReader
{
	/** @var RowReaderInterface[] */
	private array $readers;

	/** @param RowReaderInterface[]|null $readers */
	public function __construct(?array $readers = null)
	{
		$this->readers = $readers ?? [new XlsxReader(), new CsvReader()];
	}

	/** @return RowData[] */
	public function readRows(string $path): array
	{
		$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		$reader = null;
		foreach ($this->readers as $candidate) {
			if ($candidate::supports($extension)) {
				$reader = $candidate;
				break;
			}
		}
		if ($reader === null) {
			throw new ValidationException('Нужен файл .xlsx или .csv');
		}

		$rows = [];
		$number = 0;
		$first = true;
		foreach ($reader->read($path) as [$rawId, $rawUrl]) {
			$rawId = trim((string)$rawId);
			$rawUrl = trim((string)$rawUrl);
			if ($rawId === '' && $rawUrl === '') {
				continue;                                   // пустая строка
			}
			if ($first) {
				// заголовком может быть только самая первая непустая строка с нечисловым ID;
				// такая же строка дальше по файлу — это брак, она попадает в отчёт как некорректная
				$first = false;
				if (!ctype_digit($rawId)) {
					continue;
				}
			}
			$rows[] = RowData::fromRaw(++$number, $rawId, $rawUrl);
		}
		return $rows;
	}
}
