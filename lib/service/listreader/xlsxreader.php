<?php
namespace Abcwww\Imageimport\Service\ListReader;

use Abcwww\Imageimport\Service\Exception\ValidationException;

/** Чтение xlsx первого листа без внешних библиотек: ZipArchive + SimpleXML. */
final class XlsxReader implements RowReaderInterface
{
	private const RELATIONSHIP_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	public static function supports(string $extension): bool
	{
		return $extension === 'xlsx';
	}

	public function read(string $path): iterable
	{
		if (!class_exists('ZipArchive')) {
			throw new ValidationException('Нужно расширение PHP: zip');
		}
		$zip = new \ZipArchive();
		if ($zip->open($path) !== true) {
			throw new ValidationException('Не удалось открыть xlsx');
		}
		try {
			$shared = $this->readSharedStrings($zip);

			$sheetName = $this->firstSheetName($zip);
			$sheetXml = (string)$zip->getFromName($sheetName);
			if ($sheetXml === '') {
				return;
			}
			$sheet = @simplexml_load_string($sheetXml);
			if ($sheet === false) {
				throw new ValidationException('Не удалось разобрать лист xlsx');
			}

			foreach ($sheet->sheetData->row as $row) {
				$cells = [];
				foreach ($row->c as $cell) {
					$column = preg_replace('~\d+~', '', (string)$cell['r']);
					$type = (string)$cell['t'];
					if ($type === 's') {
						$value = $shared[(int)$cell->v] ?? '';
					} elseif ($type === 'inlineStr') {
						$value = (string)$cell->is->t;
					} else {
						$value = (string)$cell->v;
					}
					$cells[$column] = trim($value);
				}
				yield [$cells['A'] ?? '', $cells['B'] ?? ''];
			}
		} finally {
			$zip->close();
		}
	}

	/** @return string[] */
	private function readSharedStrings(\ZipArchive $zip): array
	{
		$xml = $zip->getFromName('xl/sharedStrings.xml');
		if ($xml === false || $xml === '') {
			return [];
		}
		$root = @simplexml_load_string($xml);
		if ($root === false) {
			return [];
		}
		$shared = [];
		foreach ($root->si as $item) {
			$text = '';
			if (isset($item->t)) {
				$text = (string)$item->t;
			} else {
				foreach ($item->r as $run) {
					$text .= (string)$run->t;   // rich text: текст разбит на фрагменты
				}
			}
			$shared[] = $text;
		}
		return $shared;
	}

	/** Имя первого листа внутри архива: по умолчанию xl/worksheets/sheet1.xml, иначе из связей книги. */
	private function firstSheetName(\ZipArchive $zip): string
	{
		$default = 'xl/worksheets/sheet1.xml';
		$book = $zip->getFromName('xl/workbook.xml');
		$relations = $zip->getFromName('xl/_rels/workbook.xml.rels');
		if ($book === false || $relations === false) {
			return $default;
		}
		$bookRoot = @simplexml_load_string($book);
		$first = $bookRoot === false ? null : ($bookRoot->sheets->sheet[0] ?? null);
		if ($first === null) {
			return $default;
		}
		$relationId = (string)$first->attributes(self::RELATIONSHIP_NS)['id'];
		$relationsRoot = @simplexml_load_string($relations);
		if ($relationId === '' || $relationsRoot === false) {
			return $default;
		}
		foreach ($relationsRoot->Relationship as $relation) {
			if ((string)$relation['Id'] !== $relationId) {
				continue;
			}
			$target = ltrim((string)$relation['Target'], '/');
			if ($target === '') {
				return $default;
			}
			return strpos($target, 'xl/') === 0 ? $target : 'xl/' . $target;
		}
		return $default;
	}
}
