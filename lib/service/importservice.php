<?php
namespace Abcwww\Imageimport\Service;

use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Dto\BatchResult;
use Abcwww\Imageimport\Dto\CleanupResult;
use Abcwww\Imageimport\Dto\ImportOptions;
use Abcwww\Imageimport\Dto\RowData;
use Abcwww\Imageimport\Dto\RowResult;
use Abcwww\Imageimport\Repository\ElementRepositoryInterface;
use Abcwww\Imageimport\Repository\ImportItemRepository;
use Abcwww\Imageimport\Repository\ImportItemTable;
use Abcwww\Imageimport\Repository\ImportSessionRepository;
use Abcwww\Imageimport\Repository\ImportSessionTable;
use Abcwww\Imageimport\Service\Exception\NotFoundException;
use Abcwww\Imageimport\Service\Exception\ValidationException;
use Abcwww\Imageimport\Service\Image\FileStorage;
use Abcwww\Imageimport\Service\ListReader\ListReader;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UserTable;

/**
 * Сценарии импорта: создать сессию из файла, обработать порцию строк, продолжить,
 * повторить ошибки, посмотреть историю, выгрузить отчёт, почистить каталог.
 */
final class ImportService
{
	/** Больше строк в одном списке не принимаем — большой файл нужно разбить. */
	public const MAX_ROWS = 50000;
	/** Лимит размера файла списка, байт. */
	public const MAX_LIST_FILE_BYTES = 10485760;
	public const HISTORY_PER_PAGE = 30;

	private ModuleOptions $config;
	private FileStorage $storage;
	private ImportSessionRepository $sessions;
	private ImportItemRepository $items;
	private ElementRepositoryInterface $elements;

	/** @var array<int, string> кэш имён пользователей за запрос */
	private array $userNames = [];

	public function __construct(
		ModuleOptions $config,
		FileStorage $storage,
		ImportSessionRepository $sessions,
		ImportItemRepository $items,
		ElementRepositoryInterface $elements
	) {
		$this->config = $config;
		$this->storage = $storage;
		$this->sessions = $sessions;
		$this->items = $items;
		$this->elements = $elements;
	}

	// ================================================================ запуск

	/**
	 * Принимает файл списка, разбирает его и создаёт сессию импорта.
	 * @param array<string, mixed> $upload элемент $_FILES
	 * @return array{session:int,total:int,notices:string[]}
	 */
	public function createSession(array $upload, ImportOptions $options, int $userId): array
	{
		$originalName = (string)($upload['name'] ?? '');
		if (!in_array(strtolower(pathinfo($originalName, PATHINFO_EXTENSION)), ['xlsx', 'csv'], true)) {
			throw new ValidationException('Нужен файл .xlsx или .csv');
		}
		$uploadError = (int)($upload['error'] ?? UPLOAD_ERR_OK);
		if ($uploadError !== UPLOAD_ERR_OK) {
			throw new ValidationException($this->uploadErrorMessage($uploadError));
		}

		$sessionId = $this->sessions->create([
			'CREATED_BY' => $userId,
			'FILE_NAME' => mb_substr($originalName, 0, 255),
			'OPTIONS' => $options->toJson(),
		]);

		try {
			$listPath = $this->storage->saveUpload($upload, $sessionId);
			// путь записываем сразу, чтобы неудачная сессия удалила за собой и файл списка
			$this->sessions->update($sessionId, ['FILE_PATH' => $listPath]);
			$rows = (new ListReader())->readRows($this->storage->absolute($listPath));
			if ($rows === []) {
				throw new ValidationException('В файле нет строк с данными');
			}
			if (count($rows) > self::MAX_ROWS) {
				throw new ValidationException('В файле больше ' . self::MAX_ROWS . ' строк — разбейте список на части');
			}
			$this->items->insertMany($sessionId, $rows);

			$notices = (new EnvironmentChecker($this->config, $this->processorFactory()))->check($options);
			$this->sessions->update($sessionId, [
				'TOTAL' => count($rows),
				'NOTICE' => (string)json_encode($notices, JSON_UNESCAPED_UNICODE),
			]);
		} catch (\Throwable $e) {
			$this->deleteSession($sessionId);     // неудачная сессия не должна оставлять мусор
			throw $e;
		}

		return ['session' => $sessionId, 'total' => count($rows), 'notices' => $notices];
	}

	/** Обрабатывает следующую порцию ожидающих строк. */
	public function processBatch(int $sessionId): BatchResult
	{
		$session = $this->requireSession($sessionId);
		$options = $this->sessionOptions($session);

		$result = new BatchResult();
		$result->total = (int)$session['TOTAL'];

		if (empty($session['DATE_START'])) {
			$this->sessions->update($sessionId, ['DATE_START' => new DateTime()]);
		}

		$batch = $this->items->claimBatch($sessionId, $this->config->batchSize());
		if ($batch !== []) {
			$processor = $this->processorFactory()->create($options, $sessionId);
			foreach ($batch as $item) {
				$row = RowData::fromItem($item);
				try {
					$rowResult = $processor->process($row);
				} catch (\Throwable $e) {
					// сбой шага (сайт-источник недоступен, ошибка API) — ошибка строки, а не всего импорта
					$rowResult = RowResult::error($e->getMessage());
				}
				$this->items->saveResult((int)$item['ID'], $rowResult);
				$result->rows[] = $rowResult->toArray((int)$item['ID'], $row->elementId, $row->url);
			}
		}

		$unfinished = $this->items->countUnfinished($sessionId);
		$fields = ['STATUS' => $unfinished > 0 ? ImportSessionTable::STATUS_PROCESSING : ImportSessionTable::STATUS_DONE];
		if ($unfinished === 0) {
			$fields['DATE_FINISH'] = new DateTime();
		}
		$this->sessions->update($sessionId, $fields);

		$result->stat = $this->items->counters($sessionId);
		$result->processed = max(0, $result->total - $unfinished);
		$result->done = $unfinished === 0;
		return $result;
	}

	/**
	 * Возвращает в очередь зависшие строки — после обрыва обработки (закрыли вкладку).
	 * Строка считается зависшей, если она числится «в работе» дольше 10 минут: более свежие
	 * может обрабатывать ещё живой запрос, и повторная обработка задвоила бы картинку.
	 * @return int сколько строк возвращено в очередь
	 */
	public function resumeSession(int $sessionId): int
	{
		$session = $this->requireSession($sessionId);
		if ((string)$session['STATUS'] === ImportSessionTable::STATUS_DONE) {
			throw new ValidationException('Импорт уже завершён');
		}
		$released = $this->items->releaseProcessing($sessionId);
		$this->sessions->update($sessionId, [
			'STATUS' => ImportSessionTable::STATUS_PROCESSING,
			'DATE_FINISH' => null,
		]);
		return $released;
	}

	/** Ставит ошибочные строки обратно в очередь — повтор для временных сбоев. */
	public function retryErrors(int $sessionId): void
	{
		$session = $this->requireSession($sessionId);
		if ($this->items->retryErrors($sessionId) > 0) {
			$this->sessions->update($sessionId, [
				'STATUS' => ImportSessionTable::STATUS_PROCESSING,
				'DATE_FINISH' => null,
			]);
		}
	}

	// ================================================================ чтение

	/** @return array<string, mixed> данные сессии для страницы импорта */
	public function getSessionInfo(int $sessionId): array
	{
		$session = $this->requireSession($sessionId);
		$options = $this->sessionOptions($session);
		$stat = $this->items->counters($sessionId);
		$notices = json_decode((string)($session['NOTICE'] ?? ''), true);
		$status = (string)$session['STATUS'];

		return [
			'id' => $sessionId,
			'fileName' => (string)$session['FILE_NAME'],
			'dateCreate' => (string)$session['DATE_CREATE'],
			'status' => $status,
			'done' => $status === ImportSessionTable::STATUS_DONE,
			'optionsSummary' => $options->summary(),
			'total' => (int)$session['TOTAL'],
			'stat' => $stat,
			'notices' => is_array($notices) ? array_values($notices) : [],
			'canResume' => $stat['pending'] > 0 || $stat['processing'] > 0,
			'hasErrors' => $stat['error'] > 0,
		];
	}

	/**
	 * Строки сессии постранично — для таблицы результатов.
	 * @param string[]|null $statuses фильтр по статусам или null — все
	 * @return array{rows:array,offset:int,total:int,done:bool}
	 */
	public function getRows(int $sessionId, int $offset = 0, int $limit = 500, ?array $statuses = null): array
	{
		$session = $this->requireSession($sessionId);
		$offset = max(0, $offset);
		$limit = min(1000, max(1, $limit));

		$rows = [];
		foreach ($this->items->getItems($sessionId, $statuses, $limit, $offset) as $item) {
			$rows[] = [
				'itemId' => (int)$item['ID'],
				'id' => (int)$item['ELEMENT_ID'],
				'url' => (string)$item['URL'],
				'status' => (string)$item['STATUS'],
				'reason' => (string)($item['REASON'] ?? ''),
			];
		}
		$total = $statuses === null
			? (int)$session['TOTAL']
			: ImportItemTable::getCount(['=SESSION_ID' => $sessionId, '=STATUS' => $statuses]);
		return ['rows' => $rows, 'offset' => $offset + count($rows), 'total' => $total, 'done' => count($rows) < $limit];
	}

	/** @return string[] статусы строк, по которым можно фильтровать таблицу результатов */
	public function itemStatuses(): array
	{
		return [
			ImportItemTable::STATUS_OK,
			ImportItemTable::STATUS_REJECTED,
			ImportItemTable::STATUS_ERROR,
			ImportItemTable::STATUS_SKIP,
		];
	}

	/**
	 * История импортов.
	 * @return array{sessions:array,total:int,page:int,pages:int}
	 */
	public function listSessions(?string $status = null, int $page = 1): array
	{
		$filter = [];
		if ($status !== null && in_array($status, $this->sessionStatuses(), true)) {
			$filter['=STATUS'] = $status;
		}
		$page = max(1, $page);
		$total = $this->sessions->count($filter);
		$rows = $this->sessions->getList($filter, self::HISTORY_PER_PAGE, ($page - 1) * self::HISTORY_PER_PAGE);
		$counters = $this->items->countersForSessions(array_map(static fn($row) => (int)$row['ID'], $rows));

		$sessions = [];
		foreach ($rows as $row) {
			$sessions[] = [
				'id' => (int)$row['ID'],
				'dateCreate' => (string)$row['DATE_CREATE'],
				'fileName' => (string)$row['FILE_NAME'],
				'userName' => $this->userName((int)$row['CREATED_BY']),
				'status' => (string)$row['STATUS'],
				'mode' => $this->sessionOptions($row)->summary(),
				'total' => (int)$row['TOTAL'],
				'stat' => $counters[(int)$row['ID']] ?? [],
			];
		}

		return [
			'sessions' => $sessions,
			'total' => $total,
			'page' => $page,
			'pages' => max(1, (int)ceil($total / self::HISTORY_PER_PAGE)),
		];
	}

	/** @return string[] допустимые статусы сессии */
	public function sessionStatuses(): array
	{
		return [
			ImportSessionTable::STATUS_NEW,
			ImportSessionTable::STATUS_PROCESSING,
			ImportSessionTable::STATUS_DONE,
		];
	}

	/** CSV-отчёт по всем строкам сессии. */
	public function buildCsv(int $sessionId): string
	{
		$this->requireSession($sessionId);
		return (new CsvReportBuilder())->build($this->items->iterateAll($sessionId));
	}

	// ================================================================ удаление

	public function deleteSession(int $sessionId): void
	{
		$session = $this->sessions->get($sessionId);
		if ($session === null) {
			return;
		}
		$this->items->deleteBySession($sessionId);
		$this->sessions->delete($sessionId);
		$this->storage->deleteSessionFiles($sessionId, (string)($session['FILE_PATH'] ?? ''));
	}

	/** Удаляет из каталога хранения всё, что старше срока защиты из настроек. */
	public function cleanup(): CleanupResult
	{
		return (new Cleaner())->run($this->storage->root(), $this->config->cleanupProtectMinutes() * 60);
	}

	// ================================================================ внутреннее

	private function processorFactory(): ProcessorFactory
	{
		return new ProcessorFactory($this->config, $this->storage, $this->elements);
	}

	/** @throws NotFoundException */
	private function requireSession(int $sessionId): array
	{
		$session = $sessionId > 0 ? $this->sessions->get($sessionId) : null;
		if ($session === null) {
			throw new NotFoundException('Сессия импорта не найдена');
		}
		return $session;
	}

	private function sessionOptions(array $session): ImportOptions
	{
		$decoded = json_decode((string)($session['OPTIONS'] ?? ''), true);
		return ImportOptions::fromArray(is_array($decoded) ? $decoded : []);
	}

	private function userName(int $userId): string
	{
		if ($userId <= 0) {
			return '—';
		}
		if (!array_key_exists($userId, $this->userNames)) {
			$name = '—';
			$user = UserTable::getRow([
				'filter' => ['ID' => $userId],
				'select' => ['LOGIN', 'NAME', 'LAST_NAME'],
			]);
			if ($user !== null) {
				$fullName = trim((string)$user['NAME'] . ' ' . (string)$user['LAST_NAME']);
				$name = $fullName !== '' ? $fullName . ' (' . (string)$user['LOGIN'] . ')' : (string)$user['LOGIN'];
			}
			$this->userNames[$userId] = $name;
		}
		return $this->userNames[$userId];
	}

	private function uploadErrorMessage(int $code): string
	{
		$messages = [
			UPLOAD_ERR_INI_SIZE => 'Файл больше разрешения upload_max_filesize в настройках PHP',
			UPLOAD_ERR_FORM_SIZE => 'Файл больше лимита формы',
			UPLOAD_ERR_PARTIAL => 'Файл загружен не полностью',
			UPLOAD_ERR_NO_FILE => 'Файл не получен',
			UPLOAD_ERR_NO_TMP_DIR => 'На сервере нет каталога для временных файлов (загрузка невозможна)',
			UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл на диск сервера',
		];
		return $messages[$code] ?? ('Ошибка загрузки файла, код ' . $code);
	}
}
