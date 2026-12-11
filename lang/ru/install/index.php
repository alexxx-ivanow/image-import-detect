<?php
// Установщик модуля (install/index.php)
$MESS['ABCWWW_IMAGEIMPORT_MODULE_NAME'] = 'Импорт фото товаров';
$MESS['ABCWWW_IMAGEIMPORT_MODULE_DESCRIPTION'] = 'Импорт фото товаров из файла (ID товара | URL): проверка безопасности, минимальной ширины и водяных знаков (Tesseract, AI), обрезка полей, запись в PREVIEW_PICTURE, DETAIL_PICTURE и свойства-галереи. Разработчик: АБВ сайт, https://www.abcwww.ru/';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_TITLE'] = 'Установка модуля «Импорт фото товаров»';
$MESS['ABCWWW_IMAGEIMPORT_UNINSTALL_TITLE'] = 'Удаление модуля «Импорт фото товаров»';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_ACCESS_DENIED'] = 'Установить и удалить модуль может только администратор';

$MESS['ABCWWW_IMAGEIMPORT_INSTALL_ERROR_TABLES'] = 'Не удалось создать таблицы модуля, установка отменена:';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_ALREADY_INSTALLED'] = 'Модуль уже был установлен — таблицы и настройки сохранены.';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_ADMIN_OK'] = 'Страницы администрирования установлены в';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_ADMIN_FAIL'] = 'PHP не смог записать страницы администрирования: %1$s. Модуль установлен, но пункты меню не откроются, пока не скопировать файлы вручную: cp %2$s/*.php %3$s/ (либо дайте PHP право записи в каталог %3$s).';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_STORAGE_OK'] = 'Каталог хранения готов к записи:';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_STORAGE_FAIL'] = 'Каталог хранения не готов:';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_STORAGE_FIX'] = 'Импорт не заработает, пока не выполнить на сервере команду';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_TESSERACT_OK'] = 'Tesseract найден:';$MESS['ABCWWW_IMAGEIMPORT_INSTALL_TESSERACT_FAIL'] = 'Tesseract не найден — OCR-проверка водяных знаков работать не будет. Установить:';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_AI_OK'] = 'AI-провайдер настроен:';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_AI_NO_KEY'] = 'Ключ AI-провайдера не задан — задайте его в настройках модуля. Провайдер:';

$MESS['ABCWWW_IMAGEIMPORT_INSTALL_LINK_SETTINGS'] = 'Настроить модуль';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_LINK_OPEN'] = 'Открыть импорт';
$MESS['ABCWWW_IMAGEIMPORT_INSTALL_LINK_MODULES'] = 'Вернуться к списку модулей';
