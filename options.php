<?php
/**
 * Страница настроек модуля. Битрикс подключает этот файл из /bitrix/admin/settings.php
 * (Настройки > Настройки продукта > Настройки модулей) после prolog_admin_before.php
 * и до вывода шапки; повторно подключать пролог и эпилог не нужно.
 *
 * Сохранение и вывод формы — Abcwww\Imageimport\Config\OptionsForm,
 * проверка окружения — Abcwww\Imageimport\Service\DiagnosticsService.
 */

use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Config\OptionsForm;
use Abcwww\Imageimport\Service\DiagnosticsService;
use Abcwww\Imageimport\Ui\AdminPage;
use Bitrix\Main\Application;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Localization\Loc;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
	return;
}

// подключение модуля регистрирует автозагрузчик его классов (include.php)
if (!\Bitrix\Main\Loader::includeModule('abcwww.imageimport')) {
	return;
}

// в настройках лежат ключи AI-провайдеров, поэтому страница — только администраторам
if (!CurrentUser::get()->isAdmin()) {
	return;
}

Loc::loadMessages(__FILE__);

$request = Context::getCurrent()->getRequest();
$form = OptionsForm::handleRequest();

// после «Сохранить» — редирект, чтобы обновление страницы не отправляло форму повторно
// (вывод файла ядро буферизует, поэтому редирект здесь допустим)
if ($form->isJustSaved()) {
	LocalRedirect($request->getRequestedPage() . '?mid=' . urlencode(ModuleOptions::MODULE_ID) . '&lang=' . (string)LANGUAGE_ID . '&saved=Y');
}

// Кнопка «Проверить» сначала сохраняет форму, затем проверяет окружение уже с новыми значениями
$diagnostics = null;
if ($request->isPost() && $request->getPost('diag') !== null && check_bitrix_sessid() && !$form->hasErrors()) {
	$diagnostics = (new DiagnosticsService(ModuleOptions::load(), Application::getDocumentRoot()))
		->run((string)$request->getPost('diag_ai') === 'Y');
}

?>
<style><?= AdminPage::styles() ?></style>
<div class="abcwii-wrap abcwii-settings">
	<p class="abcwii-hint"><?= AdminPage::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_INTRO')) ?></p>
</div>
<?php

$form->render($diagnostics);
