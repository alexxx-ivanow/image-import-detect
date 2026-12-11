<?php
/**
 * Установщик и деинсталлятор модуля «Импорт фото товаров».
 *
 * Установка (Marketplace > Установленные решения > Установить):
 *   регистрация модуля -> таблицы из SQL -> страницы администрирования -> экран-чек-лист.
 * Удаление: экран с галкой «сохранить данные» -> страницы -> (таблицы, файлы, настройки) -> снятие с регистрации.
 *
 * Установщик считает фатальной только ошибку создания таблиц: без них модуль неработоспособен.
 * Если PHP не может записать в /bitrix/admin или в каталог хранения, модуль всё равно ставится,
 * а на экране завершения показывается, что именно не получилось и какой командой это исправить.
 *
 * Построен по официальному шаблону (docs.1c-bitrix.ru, «Архитектура модулей», «Создание модуля»):
 * класс CModule и CMain::IncludeAdminFile() — классический контракт установки модулей, замены в D7 нет.
 */

use Abcwww\Imageimport\Service\Ai\AiProviderFactory;
use Abcwww\Imageimport\Service\Image\FileStorage;
use Abcwww\Imageimport\Service\Watermark\Ocr\TesseractDetector;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\IO\File;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

/**
 * Запасной автозагрузчик классов модуля для установщика: Abcwww\Imageimport\A\B -> lib/a/b.php.
 * Во время установки модуль ещё не зарегистрирован, и автозагрузчик ядра может не найти его классы
 * (наблюдалось на одном из сайтов: «Class TesseractDetector not found» при работающем FileStorage).
 */
if (!function_exists('abcwwwImageimportInstallAutoload')) {
	function abcwwwImageimportInstallAutoload(string $className): bool
	{
		$prefix = 'Abcwww\\Imageimport\\';
		if (strncmp($className, $prefix, strlen($prefix)) !== 0) {
			return false;
		}
		$file = __DIR__ . '/../lib/' . str_replace('\\', '/', strtolower(substr($className, strlen($prefix)))) . '.php';
		if (!is_file($file)) {
			return false;
		}
		require_once $file;
		return true;
	}
	spl_autoload_register('abcwwwImageimportInstallAutoload');
}

class abcwww_imageimport extends CModule
{
	public $MODULE_ID = 'abcwww.imageimport';
	public $MODULE_VERSION;
	public $MODULE_VERSION_DATE;
	public $MODULE_NAME;
	public $MODULE_DESCRIPTION;
	public $PARTNER_NAME = 'АБВ сайт';
	public $PARTNER_URI = 'https://www.abcwww.ru/';
	/** Права на модуль настраиваются в группах пользователей (Настройки > Пользователи > Группы пользователей). */
	public $MODULE_GROUP_RIGHTS = 'Y';

	/** Файлы-обертки, которые копируются в /bitrix/admin. */
	private const ADMIN_PAGES = ['abcwww_imageimport.php', 'abcwww_imageimport_sessions.php'];

	/** Таблицы модуля. Состав колонок описан в install/db/mysql/install.sql и повторён в ORM-картах Repository\*Table. */
	private const TABLES = ['b_abcwww_imageimport_session', 'b_abcwww_imageimport_item'];

	public function __construct()
	{
		include __DIR__ . '/version.php';

		if (isset($arModuleVersion['VERSION'], $arModuleVersion['VERSION_DATE'])) {
			$this->MODULE_VERSION = (string)$arModuleVersion['VERSION'];
			$this->MODULE_VERSION_DATE = (string)$arModuleVersion['VERSION_DATE'];
		}
		$this->MODULE_NAME = (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_MODULE_NAME');
		$this->MODULE_DESCRIPTION = (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_MODULE_DESCRIPTION');
	}

	public function DoInstall()
	{
		global $USER, $APPLICATION;

		if (!$USER->IsAdmin()) {
			$APPLICATION->ThrowException((string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_ACCESS_DENIED'));
			return false;
		}
		if (!check_bitrix_sessid()) {
			return false;
		}

		if (ModuleManager::isModuleInstalled($this->MODULE_ID)) {
			// повторный запуск: таблицы и настройки уже есть, обновляются только страницы администрирования
			$report = array_merge(
				[['ok', (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_ALREADY_INSTALLED')]],
				$this->adminPagesReport()
			);
		} else {
			// классы модуля из lib/ доступны только после регистрации, поэтому регистрация идёт первой
			ModuleManager::registerModule($this->MODULE_ID);
			if (!$this->InstallDB()) {
				ModuleManager::unRegisterModule($this->MODULE_ID);
				return false;
			}
			$this->InstallFiles();

			$report = array_merge($this->adminPagesReport(), $this->storageReport(), $this->environmentReport());
		}

		$GLOBALS['ABCWII_INSTALL_REPORT'] = $report;
		// метод выводит страницу, завершает скрипт через die() — поэтому вызывается последним
		$APPLICATION->IncludeAdminFile((string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_TITLE'), __DIR__ . '/step.php');
	}

	public function DoUninstall()
	{
		global $USER, $APPLICATION;

		if (!$USER->IsAdmin()) {
			$APPLICATION->ThrowException((string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_ACCESS_DENIED'));
			return false;
		}
		if (!check_bitrix_sessid()) {
			return false;
		}

		$step = (int)Application::getInstance()->getContext()->getRequest()->get('step');
		if ($step < 2) {
			$APPLICATION->IncludeAdminFile((string)Loc::getMessage('ABCWWW_IMAGEIMPORT_UNINSTALL_TITLE'), __DIR__ . '/unstep1.php');
		}

		$keepData = (string)Application::getInstance()->getContext()->getRequest()->get('savedata') === 'Y';
		$this->UnInstallFiles();
		$this->UnInstallDB(['savedata' => $keepData]);
		ModuleManager::unRegisterModule($this->MODULE_ID);

		$GLOBALS['ABCWII_UNINSTALL_KEEP_DATA'] = $keepData;
		$APPLICATION->IncludeAdminFile((string)Loc::getMessage('ABCWWW_IMAGEIMPORT_UNINSTALL_TITLE'), __DIR__ . '/unstep2.php');
	}

	/**
	 * Создаёт таблицы модуля из install/db/<тип БД>/install.sql.
	 *
	 * Таблицы описаны явным SQL, а не Entity::createDbTable(): ORM объявляет все колонки NOT NULL
	 * и не задаёт значений по умолчанию, из-за чего множественная вставка строк без необязательных полей
	 * и сброс даты заявки в NULL ломались бы на MySQL в строгом режиме.
	 *
	 * @return bool false — таблицы не созданы (текст ошибки передан в CMain::ThrowException)
	 */
	public function InstallDB()
	{
		global $APPLICATION;

		$connection = Application::getConnection();

		try {
			// executeSqlBatch не останавливается на ошибке, поэтому результат проверяем по факту
			$errors = $connection->executeSqlBatch($this->sql('install'));
		} catch (\Throwable $e) {
			$APPLICATION->ThrowException((string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_ERROR_TABLES') . ' ' . $e->getMessage());
			return false;
		}
		$missing = array_filter(self::TABLES, static fn($table) => !$connection->isTableExists($table));

		if ($errors === [] && $missing === []) {
			return true;
		}

		// частично созданные таблицы убираем, чтобы повторная установка началась с чистого листа
		try {
			$connection->executeSqlBatch($this->sql('uninstall'));
		} catch (\Throwable $e) {
			// отчёт об исходной ошибке важнее
		}

		$APPLICATION->ThrowException(
			(string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_ERROR_TABLES') . ' '
			. ($errors !== [] ? implode('; ', $errors) : implode(', ', $missing))
		);
		return false;
	}

	/** @param array{savedata?:bool} $arParams */
	public function UnInstallDB($arParams = [])
	{
		if (!empty($arParams['savedata'])) {
			return true;
		}

		$connection = Application::getConnection();
		$connection->executeSqlBatch($this->sql('uninstall'));

		$this->deleteStorage();
		Option::delete($this->MODULE_ID);

		return true;
	}

	/** Копирует обертки административных страниц в /bitrix/admin. */
	public function InstallFiles()
	{
		CopyDirFiles(__DIR__ . '/admin', Application::getDocumentRoot() . BX_ROOT . '/admin', true, false);

		return true;
	}

	public function UnInstallFiles()
	{
		DeleteDirFiles(__DIR__ . '/admin', Application::getDocumentRoot() . BX_ROOT . '/admin');

		return true;
	}

	/** @return array<int, array{0:string,1:string}> [состояние: ok|warning|error, текст] */
	private function adminPagesReport(): array
	{
		$target = Application::getDocumentRoot() . BX_ROOT . '/admin';
		$missing = array_filter(self::ADMIN_PAGES, static fn($page) => !is_file($target . '/' . $page));
		if ($missing === []) {
			return [['ok', (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_ADMIN_OK') . ' ' . BX_ROOT . '/admin/']];
		}

		return [[
			'warning',
			sprintf(
				(string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_ADMIN_FAIL'),
				BX_ROOT . '/admin/' . implode(', ', $missing),
				dirname(__DIR__, 2) . '/install/admin',
				BX_ROOT . '/admin'
			),
		]];
	}

	/**
	 * Каталог хранения создаётся установкой, а не первым запуском: результат сразу виден на экране.
	 * Неудача не фатальна — модуль установлен, а здесь показывается команда для исправления.
	 * @return array<int, array{0:string,1:string}>
	 */
	private function storageReport(): array
	{
		try {
			$storage = new FileStorage(
				Application::getDocumentRoot(),
				(string)Option::get($this->MODULE_ID, 'storage_dir', '/upload/abcwww.imageimport/')
			);
			$storage->createStructure();
			$status = $storage->status();
		} catch (\Throwable $e) {
			return [['warning', (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_STORAGE_FAIL') . ' ' . $e->getMessage()]];
		}

		if ($status['exists'] && $status['writable']) {
			return [['ok', (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_STORAGE_OK') . ' ' . $status['root'] . ' (' . $status['owner'] . ')']];
		}

		return [[
			'warning',
			(string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_STORAGE_FAIL') . ' ' . $status['root'] . '. '
			. (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_STORAGE_FIX') . ': '
			. 'chown -R ' . $status['phpUser'] . ' ' . $status['root'],
		]];
	}

	/** Краткое состояние OCR и AI — чтобы после установки было видно, что настроить. */
	private function environmentReport(): array
	{
		$report = [];

		$binary = (string)Option::get($this->MODULE_ID, 'tesseract_path', 'tesseract');
		if (TesseractDetector::isAvailable($binary)) {
			$report[] = ['ok', (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_TESSERACT_OK') . ' ' . TesseractDetector::version($binary)];
		} else {
			$report[] = ['warning', (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_TESSERACT_FAIL')
				. ' apt install tesseract-ocr tesseract-ocr-tur tesseract-ocr-rus'];
		}

		$providerCode = (string)Option::get($this->MODULE_ID, 'ai_provider', AiProviderFactory::GIGACHAT);
		$providerKey = [
			AiProviderFactory::GIGACHAT => 'gigachat_key',
			AiProviderFactory::OPENAI => 'openai_key',
			AiProviderFactory::ANTHROPIC => 'anthropic_key',
		][$providerCode] ?? 'gigachat_key';
		$title = AiProviderFactory::getProviderTitles()[$providerCode] ?? $providerCode;

		$report[] = (string)Option::get($this->MODULE_ID, $providerKey, '') !== ''
			? ['ok', (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_AI_OK') . ' ' . $title]
			: ['warning', (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_AI_NO_KEY') . ' ' . $title];

		return $report;
	}

	/** @throws \RuntimeException SQL-файл для этой СУБД не входит в модуль */
	private function sql(string $name): string
	{
		$type = Application::getConnection()->getType();
		try {
			return (string)File::getFileContents(__DIR__ . '/db/' . $type . '/' . $name . '.sql');
		} catch (\Throwable $e) {
			throw new \RuntimeException('Нет SQL-файла ' . $name . '.sql для базы данных ' . $type, 0, $e);
		}
	}

	/** Удаляет каталог хранения. Срабатывает только для каталога внутри DOCUMENT_ROOT, не совпадающего с ним самим. */
	private function deleteStorage(): void
	{
		$documentRoot = rtrim(str_replace('\\', '/', (string)Application::getDocumentRoot()), '/');
		$relative = FileStorage::normalizeDir((string)Option::get($this->MODULE_ID, 'storage_dir', '/upload/abcwww.imageimport/'));
		if ($relative === '' || strpos($relative, '..') !== false) {
			return;
		}
		$root = $documentRoot . $relative;
		if ($root === $documentRoot || strpos($root, $documentRoot . '/') !== 0) {
			return;
		}
		FileStorage::deleteDirectory($root);
	}
}
