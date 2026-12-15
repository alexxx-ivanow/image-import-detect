<?php
namespace Abcwww\Imageimport\Quality;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Журнал качества: одна запись — одна проверка/обработка картинки Processor'ом.
 * Состав колонок повторён в install/db/mysql/install.sql.
 * Источники (SOURCE): import — импорт из файла, upload — загрузка в карточке, rework — доработка существующих.
 * Вердикт — зона (ok/fix_local/enhance/rejected); dry-проверки помечены флагом DRY и файл не трогают.
 */
class LogTable extends DataManager
{
	public const SOURCE_IMPORT = 'import';
	public const SOURCE_UPLOAD = 'upload';
	public const SOURCE_REWORK = 'rework';

	public static function getTableName(): string
	{
		return 'b_abcwww_imageimport_quality_log';
	}

	public static function getMap(): array
	{
		return [
			new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
			new IntegerField('FILE_ID', ['default_value' => 0]),
			new IntegerField('ELEMENT_ID', ['default_value' => 0]),
			new StringField('SOURCE', ['size' => 16, 'default_value' => self::SOURCE_IMPORT]),
			new StringField('VERDICT', ['size' => 16, 'default_value' => QualityVerdict::OK]),
			// dry-проверка: файл не менялся
			new BooleanField('DRY', ['values' => ['N', 'Y'], 'default_value' => 'N']),
			new TextField('METRICS_BEFORE'),
			new TextField('METRICS_AFTER'),
			// none / fix_local / enhance / skip
			new StringField('METHOD', ['size' => 16, 'default_value' => 'none']),
			new StringField('PROVIDER', ['size' => 32, 'default_value' => '']),
			// относительный путь сохранённого оригинала (для отката)
			new StringField('ORIGINAL_PATH', ['size' => 500, 'default_value' => '']),
			new TextField('MESSAGE'),
			new DatetimeField('DATE_CREATE'),
		];
	}
}
