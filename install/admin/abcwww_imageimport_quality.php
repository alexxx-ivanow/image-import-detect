<?php
/**
 * Файл-заглушка в /bitrix/admin: открывает страницу качества изображений из модуля.
 * Устанавливается модулем (install/index.php) — не редактируется вручную.
 */

// сначала ядро: getLocalPath() и подключение модуля доступны только после пролога
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

$modulePage = getLocalPath('modules/abcwww.imageimport/admin/quality.php');
if (!is_string($modulePage) || $modulePage === '') {
	require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
	ShowError('Module abcwww.imageimport is not installed.');
	require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
	return;
}

require $_SERVER['DOCUMENT_ROOT'] . $modulePage;
