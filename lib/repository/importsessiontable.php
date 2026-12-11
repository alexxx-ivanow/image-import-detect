<?php
namespace Abcwww\Imageimport\Repository;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/** Сессии импорта: один запущенный файл. Состав колонок повторён в установщике модуля (install/index.php, tableDdl). */
class ImportSessionTable extends DataManager
{
	/** Создана, обработка ещё не начиналась. */
	public const STATUS_NEW = 'NEW';
	/** Есть неотработанные строки. */
	public const STATUS_PROCESSING = 'PROCESSING';
	/** Все строки обработаны. */
	public const STATUS_DONE = 'DONE';

	public static function getTableName(): string
	{
		return 'b_abcwww_imageimport_session';
	}

	public static function getMap(): array
	{
		return [
			new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
			// ставится явно при создании сессии (ImportSessionRepository::create)
			new DatetimeField('DATE_CREATE'),
			// кто запустил импорт
			new IntegerField('CREATED_BY', ['default_value' => 0]),
			new StringField('FILE_NAME', ['size' => 255, 'default_value' => '']),
			// путь к файлу списка относительно DOCUMENT_ROOT
			new StringField('FILE_PATH', ['size' => 255, 'default_value' => '']),
			new StringField('STATUS', ['size' => 16, 'default_value' => self::STATUS_NEW]),
			new IntegerField('TOTAL', ['default_value' => 0]),
			// JSON с опциями запуска (Dto\ImportOptions)
			new TextField('OPTIONS'),
			// JSON-массив предупреждений окружения на момент запуска
			new TextField('NOTICE'),
			new DatetimeField('DATE_START'),
			new DatetimeField('DATE_FINISH'),
		];
	}
}
