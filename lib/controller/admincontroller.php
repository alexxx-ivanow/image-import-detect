<?php
namespace Abcwww\Imageimport\Controller;

use Abcwww\Imageimport\Dto\ImportOptions;
use Abcwww\Imageimport\Service\Exception\ValidationException;
use Abcwww\Imageimport\Service\ImportService;

/**
 * Обработка запросов страниц админки. Не знает ни о суперглобальных массивах, ни о выводе:
 * страница передаёт сюда разобранные данные и получает массив для JSON-ответа.
 * Исключения модуля перехватываются страницей и уходят в поле error.
 */
final class AdminController
{
	private ImportService $import;
	private int $userId;

	public function __construct(ImportService $import, int $userId)
	{
		$this->import = $import;
		$this->userId = $userId;
	}

	/**
	 * @param array $data поля запроса (POST)
	 * @param array $files загруженные файлы ($_FILES)
	 * @return array ответ для JSON
	 */
	public function handle(string $action, array $data, array $files = []): array
	{
		switch ($action) {
			case 'upload':
				$created = $this->import->createSession(
					(array)($files['listfile'] ?? []),
					ImportOptions::fromArray($data),
					$this->userId
				);
				return [
					'session' => $created['session'],
					'total' => $created['total'],
					'notices' => $created['notices'],
				];

			case 'process':
				return $this->import->processBatch($this->sessionId($data))->toArray();

			case 'info':
				$info = $this->import->getSessionInfo($this->sessionId($data));
				$info['dateCreate'] = self::formatDate((string)$info['dateCreate']);
				return $info;

			case 'rows':
				$limit = min(1000, max(1, (int)($data['limit'] ?? 500)));
				$status = (string)($data['status'] ?? '');
				$statuses = in_array($status, $this->import->itemStatuses(), true) ? [$status] : null;
				return $this->import->getRows($this->sessionId($data), max(0, (int)($data['offset'] ?? 0)), $limit, $statuses);

			case 'resume':
				$sessionId = $this->sessionId($data);
				$released = $this->import->resumeSession($sessionId);
				return ['released' => $released] + $this->import->getSessionInfo($sessionId);

			case 'retryErrors':
				$sessionId = $this->sessionId($data);
				$this->import->retryErrors($sessionId);
				return $this->import->getSessionInfo($sessionId);

			case 'cleanup':
				return $this->import->cleanup()->toArray();

			case 'deleteSession':
				$this->import->deleteSession($this->sessionId($data));
				return ['ok' => true];
		}

		throw new ValidationException('Неизвестное действие');
	}

	/** Дату из базы («2026-12-10 12:30:00») показывает в русском формате, без секунд. */
	private static function formatDate(string $date): string
	{
		$parsed = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', trim($date));
		return $parsed !== false ? $parsed->format('d.m.Y H:i') : $date;
	}

	/** @throws ValidationException */
	private function sessionId(array $data): int
	{
		$sessionId = (int)($data['session'] ?? 0);
		if ($sessionId <= 0) {
			throw new ValidationException('Не указана сессия импорта');
		}
		return $sessionId;
	}
}
