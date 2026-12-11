<?php
// Страница импорта (admin/imageimport.php)
$MESS['ABCWWW_IMAGEIMPORT_TITLE'] = 'Импорт фото товаров из файла (ID | URL)';
$MESS['ABCWWW_IMAGEIMPORT_FORM_TITLE'] = '1. Загрузите файл со списком (xlsx или csv, колонки: ID товара | URL картинки)';
$MESS['ABCWWW_IMAGEIMPORT_MIN_WIDTH'] = 'Мин. ширина, px';
$MESS['ABCWWW_IMAGEIMPORT_DESTINATION_LEGEND'] = 'Куда записывать картинку (можно сразу несколько)';
$MESS['ABCWWW_IMAGEIMPORT_TO_PREVIEW'] = 'В PREVIEW_PICTURE (анонс)';
$MESS['ABCWWW_IMAGEIMPORT_TO_DETAIL'] = 'В DETAIL_PICTURE (детальная)';
$MESS['ABCWWW_IMAGEIMPORT_MAIN_ONLY_EMPTY'] = 'Для PREVIEW/DETAIL — записывать только в пустые поля (заполненные не трогать)';
$MESS['ABCWWW_IMAGEIMPORT_SKIP_MAIN_FILLED'] = 'Пропускать товары, если хоть одно поле заполнено';
$MESS['ABCWWW_IMAGEIMPORT_TO_PROPERTY'] = 'В свойство (символьный код):';
$MESS['ABCWWW_IMAGEIMPORT_SKIP_PROPERTY_FILLED'] = 'Пропускать товары, у которых это свойство уже заполнено';
$MESS['ABCWWW_IMAGEIMPORT_MODE_LEGEND'] = 'Режим запуска и проверки';
$MESS['ABCWWW_IMAGEIMPORT_DRY_RUN'] = 'Dry-run (только проверки, ничего не пишем в Bitrix)';
$MESS['ABCWWW_IMAGEIMPORT_AI_CHECK'] = 'AI-проверка watermark';
$MESS['ABCWWW_IMAGEIMPORT_SSL_INSECURE'] = 'Отключить проверку SSL — только временно, при ошибке сертификата';
$MESS['ABCWWW_IMAGEIMPORT_SUBMIT'] = 'Загрузить и начать проверку';
$MESS['ABCWWW_IMAGEIMPORT_CLEANUP'] = 'Очистить каталог импорта';
$MESS['ABCWWW_IMAGEIMPORT_CLEANUP_HINT'] = '— удаляет старые файлы списков и скачанные картинки (файлы текущей работы не трогаются; история в базе сохраняется)';
$MESS['ABCWWW_IMAGEIMPORT_PROGRESS_CAPTION'] = '2. Обработка';
$MESS['ABCWWW_IMAGEIMPORT_ROWS_CAPTION'] = 'Строки обработано';
$MESS['ABCWWW_IMAGEIMPORT_SHOW'] = 'Показать:';
$MESS['ABCWWW_IMAGEIMPORT_FILTER_ALL'] = 'все строки';
$MESS['ABCWWW_IMAGEIMPORT_COL_ID'] = 'ID';
$MESS['ABCWWW_IMAGEIMPORT_COL_URL'] = 'URL';
$MESS['ABCWWW_IMAGEIMPORT_COL_STATUS'] = 'Статус';
$MESS['ABCWWW_IMAGEIMPORT_COL_REASON'] = 'Причина';
$MESS['ABCWWW_IMAGEIMPORT_CSV'] = 'Скачать CSV-отчёт';
$MESS['ABCWWW_IMAGEIMPORT_RESUME'] = 'Продолжить';
$MESS['ABCWWW_IMAGEIMPORT_RETRY'] = 'Повторить ошибочные строки';
$MESS['ABCWWW_IMAGEIMPORT_NEW_IMPORT'] = 'Новый импорт';
$MESS['ABCWWW_IMAGEIMPORT_HISTORY'] = 'История импортов';

// Сообщения, которые использует JavaScript страницы
$MESS['ABCWWW_IMAGEIMPORT_JS_COUNTER'] = '{done} из {total}';
$MESS['ABCWWW_IMAGEIMPORT_JS_STAT'] = 'Загружено/годно: {ok}, отклонено: {rejected}, ошибок: {error}, пропущено: {skip}';
$MESS['ABCWWW_IMAGEIMPORT_JS_NOTICES'] = 'Предупреждения:';
$MESS['ABCWWW_IMAGEIMPORT_JS_CHOOSE_FILE'] = 'выберите файл со списком';
$MESS['ABCWWW_IMAGEIMPORT_JS_AJAX_ERROR'] = 'Ошибка: {message}';
$MESS['ABCWWW_IMAGEIMPORT_JS_NOT_JSON'] = 'сервер вернул не JSON{title}. Обновите страницу и повторите.';
$MESS['ABCWWW_IMAGEIMPORT_JS_SESSION_EXPIRED'] = 'Сессия истекла, обновите страницу';
$MESS['ABCWWW_IMAGEIMPORT_JS_CONFIRM_CLEANUP'] = "Удалить старые файлы из каталога импорта?\n(файлы последних {minutes} минут не трогаются)";
$MESS['ABCWWW_IMAGEIMPORT_JS_CONFIRM_RETRY'] = 'Поставить ошибочные строки обратно в очередь и обработать их ещё раз?';
$MESS['ABCWWW_IMAGEIMPORT_JS_WAIT'] = 'Дождитесь окончания обработки';
$MESS['ABCWWW_IMAGEIMPORT_JS_CLEANUP_DONE'] = 'Удалено файлов: {deleted}, освобождено: {size} МБ';
$MESS['ABCWWW_IMAGEIMPORT_JS_SESSION_TITLE'] = 'Импорт #{id}: {file}';
$MESS['ABCWWW_IMAGEIMPORT_JS_SESSION_DETAILS'] = '{mode}; запущен {date}';
$MESS['ABCWWW_IMAGEIMPORT_JS_STUCK'] = '{count} строк всё ещё числятся «в работе» — возможно, их обрабатывает другая вкладка. Если обработка нигде не идёт, нажмите «Продолжить» через 10 минут.';
