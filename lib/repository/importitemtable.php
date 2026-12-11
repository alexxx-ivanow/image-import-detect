<?php
namespace Abcwww\Imageimport\Repository;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/** Строки файлов списков: ID товара, ссылка и результат обработки. Состав колонок повторён в установщике модуля (install/index.php, tableDdl). */
class ImportItemTable extends DataManager
{
	public const STATUS_PENDING = 'PENDING';
	/** Строка взята в работу обработчиком. */
	public const STATUS_PROCESSING = 'PROCESSING';
	public const STATUS_OK = 'OK';
	public const STATUS_REJECTED = 'REJECTED';
	public const STATUS_SKIP = 'SKIP';
	public const STATUS_ERROR = 'ERROR';

	public static function getTableName(): string
	{
		return 'b_abcwww_imageimport_item';
	}

	public static function getMap(): array
	{
		return [
			new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
			new IntegerField('SESSION_ID', ['required' => true]),
			// порядковый номер строки в файле, начиная с 1
			new IntegerField('SORT', ['default_value' => 0]),
			new IntegerField('ELEMENT_ID', ['default_value' => 0]),
			new StringField('URL', ['size' => 2000, 'default_value' => '']),
			new StringField('STATUS', ['size' => 16, 'default_value' => self::STATUS_PENDING]),
			new TextField('REASON'),
			// относительный путь обработанной картинки
			new TextField('FILE'),
			// когда строка взята в работу — чтобы отличить зависшие строки от идущей обработки
			new DatetimeField('DATE_CLAIM'),
			new DatetimeField('DATE_PROCESSED'),
		];
	}
}
