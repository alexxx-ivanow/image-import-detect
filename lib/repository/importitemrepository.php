<?php
namespace Abcwww\Imageimport\Repository;

use Abcwww\Imageimport\Dto\RowData;
use Abcwww\Imageimport\Dto\RowResult;
use Abcwww\Imageimport\Service\Exception\ImportException;
use Bitrix\Main\Application;
use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\Type\DateTime;

/** Строки файлов списков (b_abcwww_imageimport_item). */
final class ImportItemRepository
{
	/** Строка в статусе «в работе» дольше этого времени считается зависшей (вкладку закрыли посреди порции). */
	private const STALE_SECONDS = 600;

	/** Ключи счётчиков: четыре итоговых статуса и два «незавершённых». */
	private const STAT_KEYS = ['ok', 'rejected', 'error', 'skip', 'pending', 'processing'];

	/** @param RowData[] $rows */
	public function insertMany(int $sessionId, array $rows): void
	{
		$batch = [];
		foreach ($rows as $row) {
			$batch[] = [
				'SESSION_ID' => $sessionId,
				'SORT' => $row->sort,
				'ELEMENT_ID' => $row->elementId,
				'URL' => mb_substr($row->url, 0, 2000),
				'STATUS' => ImportItemTable::STATUS_PENDING,
			];
		}
		if ($batch === []) {
			return;
		}

		// множественная вставка: одна строка через ORM — это отдельный запрос и события
		$connection = Application::getConnection();
		if (method_exists($connection, 'addMulti')) {
			foreach (array_chunk($batch, 100) as $chunk) {
				$connection->addMulti(ImportItemTable::getTableName(), $chunk);
			}
			return;
		}
		foreach ($batch as $fields) {
			ImportItemTable::add($fields);
		}
	}

	/**
	 * Атомарно забирает до $limit ожидающих строк в работу.
	 * Строка помечается условным UPDATE: если её уже забрал другой обработчик, строка пропускается.
	 *
	 * @return array<int, array>
	 */
	public function claimBatch(int $sessionId, int $limit): array
	{
		$candidates = ImportItemTable::getList([
			'filter' => ['=SESSION_ID' => $sessionId, '=STATUS' => ImportItemTable::STATUS_PENDING],
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'limit' => max(1, $limit),
			'select' => ['ID', 'SESSION_ID', 'SORT', 'ELEMENT_ID', 'URL', 'STATUS'],
		])->fetchAll();

		$connection = Application::getConnection();
		$now = date('Y-m-d H:i:s');
		$claimed = [];
		foreach ($candidates as $row) {
			$id = (int)$row['ID'];
			$connection->queryExecute(
				'UPDATE `' . ImportItemTable::getTableName() . '`'
				. ' SET STATUS = "' . ImportItemTable::STATUS_PROCESSING . '", DATE_CLAIM = "' . $now . '"'
				. ' WHERE ID = ' . $id . ' AND STATUS = "' . ImportItemTable::STATUS_PENDING . '"'
			);
			if ((int)$connection->getAffectedRowsCount() === 1) {
				$row['STATUS'] = ImportItemTable::STATUS_PROCESSING;
				$claimed[] = $row;
			}
		}
		return $claimed;
	}

	/** @throws ImportException */
	public function saveResult(int $itemId, RowResult $result): void
	{
		$update = ImportItemTable::update($itemId, [
			'STATUS' => $result->status,
			'REASON' => $result->reason,
			'FILE' => $result->file,
			'DATE_PROCESSED' => new DateTime(),
		]);
		if (!$update->isSuccess()) {
			throw new ImportException('Не удалось сохранить результат строки: ' . implode('; ', $update->getErrorMessages()));
		}
	}

	/** Возвращает в очередь строки, взятые в работу, но не завершённые (например, закрыли вкладку). */
	public function releaseProcessing(int $sessionId, bool $onlyStale = true): int
	{
		$filter = ['=SESSION_ID' => $sessionId, '=STATUS' => ImportItemTable::STATUS_PROCESSING];
		if ($onlyStale) {
			$filter['<DATE_CLAIM'] = DateTime::createFromTimestamp(time() - self::STALE_SECONDS);
		}
		return $this->moveToPending($filter);
	}

	/** Ставит ошибочные строки обратно в очередь (повтор для временных сбоев: сайт источника, API). */
	public function retryErrors(int $sessionId): int
	{
		return $this->moveToPending(['=SESSION_ID' => $sessionId, '=STATUS' => ImportItemTable::STATUS_ERROR]);
	}

	/** @param array $filter */
	private function moveToPending(array $filter): int
	{
		$ids = [];
		$rows = ImportItemTable::getList(['filter' => $filter, 'select' => ['ID']]);
		while ($row = $rows->fetch()) {
			$ids[] = (int)$row['ID'];
		}
		foreach (array_chunk($ids, 500) as $chunk) {
			ImportItemTable::updateMulti($chunk, ['STATUS' => ImportItemTable::STATUS_PENDING, 'DATE_CLAIM' => null]);
		}
		return count($ids);
	}

	/**
	 * Счётчики по статусам — считаются запросом, а не накапливаются между порциями.
	 * @return array{ok:int,rejected:int,error:int,skip:int,pending:int,processing:int}
	 */
	public function counters(int $sessionId): array
	{
		$all = $this->countersForSessions([$sessionId]);
		return $all[$sessionId] ?? self::emptyCounters();
	}

	/**
	 * Счётчики сразу для нескольких сессий (один запрос).
	 * @param int[] $sessionIds
	 * @return array<int, array{ok:int,rejected:int,error:int,skip:int,pending:int,processing:int}>
	 */
	public function countersForSessions(array $sessionIds): array
	{
		$sessionIds = array_values(array_unique(array_map('intval', $sessionIds)));
		$result = [];
		if ($sessionIds === []) {
			return $result;
		}

		$rows = ImportItemTable::getList([
			'filter' => ['=SESSION_ID' => $sessionIds],
			'runtime' => [new ExpressionField('CNT', 'COUNT(*)')],
			'select' => ['SESSION_ID', 'STATUS', 'CNT'],
			'group' => ['SESSION_ID', 'STATUS'],
		]);
		while ($row = $rows->fetch()) {
			$sessionId = (int)$row['SESSION_ID'];
			$result[$sessionId] ??= self::emptyCounters();
			// в базе статус записан заглавными (OK, REJECTED…), наружу отдаём ключи в нижнем регистре
			$key = strtolower((string)$row['STATUS']);
			if (isset($result[$sessionId][$key])) {
				$result[$sessionId][$key] = (int)$row['CNT'];
			}
		}
		return $result;
	}

	/** Строк со статусами PENDING и PROCESSING — ещё не обработано. */
	public function countUnfinished(int $sessionId): int
	{
		return ImportItemTable::getCount([
			'=SESSION_ID' => $sessionId,
			'=STATUS' => [ImportItemTable::STATUS_PENDING, ImportItemTable::STATUS_PROCESSING],
		]);
	}

	/**
	 * @param string[]|null $statuses фильтр по статусам или null — все
	 * @return array<int, array>
	 */
	public function getItems(int $sessionId, ?array $statuses = null, int $limit = 500, int $offset = 0): array
	{
		$filter = ['=SESSION_ID' => $sessionId];
		if ($statuses !== null) {
			$filter['=STATUS'] = $statuses;
		}
		return ImportItemTable::getList([
			'filter' => $filter,
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'limit' => $limit,
			'offset' => $offset,
			'select' => ['ID', 'SORT', 'ELEMENT_ID', 'URL', 'STATUS', 'REASON', 'FILE'],
		])->fetchAll();
	}

	/** Построчный обход всех строк сессии без загрузки в память — для CSV-отчёта. */
	public function iterateAll(int $sessionId): iterable
	{
		$lastId = 0;
		do {
			$rows = ImportItemTable::getList([
				'filter' => ['=SESSION_ID' => $sessionId, '>ID' => $lastId],
				'order' => ['ID' => 'ASC'],
				'limit' => 1000,
				'select' => ['ID', 'SORT', 'ELEMENT_ID', 'URL', 'STATUS', 'REASON', 'FILE'],
			]);
			$count = 0;
			while ($row = $rows->fetch()) {
				$lastId = (int)$row['ID'];
				$count++;
				yield $row;
			}
		} while ($count > 0);
	}

	/** Удаляет все строки сессии одним запросом: у таблицы нет обработчиков событий ORM, а строк могут быть десятки тысяч. */
	public function deleteBySession(int $sessionId): void
	{
		Application::getConnection()->queryExecute(
			'DELETE FROM `' . ImportItemTable::getTableName() . '` WHERE SESSION_ID = ' . (int)$sessionId
		);
	}

	/** @return array{ok:int,rejected:int,error:int,skip:int,pending:int,processing:int} */
	private static function emptyCounters(): array
	{
		$counters = [];
		foreach (self::STAT_KEYS as $key) {
			$counters[$key] = 0;
		}
		return $counters;
	}
}
