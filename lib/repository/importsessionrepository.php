<?php
namespace Abcwww\Imageimport\Repository;

use Abcwww\Imageimport\Service\Exception\ImportException;
use Bitrix\Main\Type\DateTime;

/** Сессии импорта (b_abcwww_imageimport_session). */
final class ImportSessionRepository
{
	public function get(int $id): ?array
	{
		$row = ImportSessionTable::getByPrimary($id, ['select' => ['*']])->fetch();
		return is_array($row) ? $row : null;
	}

	/** @throws ImportException */
	public function create(array $fields): int
	{
		$fields += ['DATE_CREATE' => new DateTime()];
		$result = ImportSessionTable::add($fields);
		if (!$result->isSuccess()) {
			throw new ImportException('Не удалось создать сессию импорта: ' . implode('; ', $result->getErrorMessages()));
		}
		return (int)$result->getId();
	}

	/** @throws ImportException */
	public function update(int $id, array $fields): void
	{
		if ($fields === []) {
			return;
		}
		$result = ImportSessionTable::update($id, $fields);
		if (!$result->isSuccess()) {
			throw new ImportException('Не удалось обновить сессию импорта: ' . implode('; ', $result->getErrorMessages()));
		}
	}

	public function delete(int $id): void
	{
		ImportSessionTable::delete($id);
	}

	/**
	 * @param array $filter фильтр в формате ORM, например ['=STATUS' => 'DONE']
	 * @return array<int, array>
	 */
	public function getList(array $filter = [], int $limit = 30, int $offset = 0): array
	{
		return ImportSessionTable::getList([
			'filter' => $filter,
			'order' => ['ID' => 'DESC'],
			'limit' => $limit,
			'offset' => $offset,
			'select' => ['*'],
		])->fetchAll();
	}

	/** @param array $filter фильтр в формате ORM */
	public function count(array $filter = []): int
	{
		return ImportSessionTable::getCount($filter);
	}
}
