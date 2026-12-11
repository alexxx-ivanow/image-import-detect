<?php
namespace Abcwww\Imageimport;

use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Repository\IblockElementRepository;
use Abcwww\Imageimport\Repository\ImportItemRepository;
use Abcwww\Imageimport\Repository\ImportSessionRepository;
use Abcwww\Imageimport\Service\Image\FileStorage;
use Abcwww\Imageimport\Service\ImportService;
use Bitrix\Main\Application;

/** Точка сборки сервиса импорта: связывает настройки, хранилище и репозитории. */
final class ServiceFactory
{
	public static function createImportService(?ModuleOptions $config = null): ImportService
	{
		$config = $config ?? ModuleOptions::load();
		return new ImportService(
			$config,
			new FileStorage(Application::getDocumentRoot(), $config->storageDir()),
			new ImportSessionRepository(),
			new ImportItemRepository(),
			new IblockElementRepository()
		);
	}
}
