<?php
/**
 * Пункт меню административного раздела: «Сервисы» -> «Импорт фото товаров».
 * Битрикс сам подключает этот файл у установленных модулей при построении меню.
 */

use Abcwww\Imageimport\Access\AccessService;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Loader;

// классы модуля доступны только после его подключения
if (!Loader::includeModule('abcwww.imageimport')) {
	return false;
}

Loc::loadMessages(__FILE__);

// пункт меню показывается только тем, кто может пользоваться импортом (правило общее со страницей);
// пользователи без доступа вообще не должны видеть ссылку на инструмент
$allowedGroups = json_decode((string)Option::get('abcwww.imageimport', 'access_groups', '[]'), true);
if (
	!AccessService::canUse(
		(bool)$USER->IsAdmin(),
		(string)$APPLICATION->GetGroupRight('abcwww.imageimport'),
		(array)$USER->GetUserGroupArray(),
		is_array($allowedGroups) ? $allowedGroups : []
	)
) {
	return false;
}

return [
	'parent_menu' => 'global_menu_services',
	'section' => 'abcwww_imageimport',
	'sort' => 1500,
	'text' => Loc::getMessage('ABCWWW_IMAGEIMPORT_MENU_ROOT'),
	'title' => Loc::getMessage('ABCWWW_IMAGEIMPORT_MENU_ROOT_TITLE'),
	'url' => 'abcwww_imageimport.php?lang=' . LANGUAGE_ID,
	'items_id' => 'menu_abcwww_imageimport',
	'items' => [
		[
			'text' => Loc::getMessage('ABCWWW_IMAGEIMPORT_MENU_IMPORT'),
			'url' => 'abcwww_imageimport.php?lang=' . LANGUAGE_ID,
			'title' => Loc::getMessage('ABCWWW_IMAGEIMPORT_MENU_IMPORT_TITLE'),
		],
		[
			'text' => Loc::getMessage('ABCWWW_IMAGEIMPORT_MENU_SESSIONS'),
			'url' => 'abcwww_imageimport_sessions.php?lang=' . LANGUAGE_ID,
			'title' => Loc::getMessage('ABCWWW_IMAGEIMPORT_MENU_SESSIONS_TITLE'),
		],
		[
			'text' => Loc::getMessage('ABCWWW_IMAGEIMPORT_MENU_QUALITY'),
			'url' => 'abcwww_imageimport_quality.php?lang=' . LANGUAGE_ID,
			'title' => Loc::getMessage('ABCWWW_IMAGEIMPORT_MENU_QUALITY_TITLE'),
		],
	],
];
