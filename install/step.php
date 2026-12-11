<?php
/**
 * Экран завершения установки: чек-лист того, что получилось, и команды для того, что нет.
 * Подключается установщиком через CMain::IncludeAdminFile уже внутри оформления админки.
 * Свойства объекта модуля здесь недоступны — данные переданы через $GLOBALS['ABCWII_INSTALL_REPORT'].
 */

use Abcwww\Imageimport\Ui\AdminPage;
use Bitrix\Main\Localization\Loc;

if (!check_bitrix_sessid()) {
	return;
}

Loc::loadMessages(__FILE__);

/** @var array<int, array{0:string,1:string}> $report [состояние: ok|warning|error, текст] */
$report = (array)($GLOBALS['ABCWII_INSTALL_REPORT'] ?? []);
$adminUrl = BX_ROOT . '/admin/';
?>

<style><?= AdminPage::styles() ?></style>

<?php CAdminMessage::ShowNote((string)Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_DONE')); ?>

<div style="max-width:900px;">
	<?php foreach ($report as [$state, $text]): ?>
		<div class="<?= $state === 'ok' ? 'abcwii-ok' : ($state === 'warning' ? 'abcwii-warn' : 'abcwii-error') ?>">
			<?= AdminPage::escape($text) ?>
		</div>
	<?php endforeach; ?>

	<div class="abcwii-actions">
		<a class="adm-btn" href="<?= AdminPage::escape($adminUrl . 'settings.php?mid=abcwww.imageimport&lang=' . LANGUAGE_ID) ?>"><?= AdminPage::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_LINK_SETTINGS')) ?></a>
		<a class="adm-btn" href="<?= AdminPage::escape($adminUrl . 'abcwww_imageimport.php?lang=' . LANGUAGE_ID) ?>"><?= AdminPage::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_LINK_OPEN')) ?></a>
		<a class="adm-btn" href="<?= AdminPage::escape($adminUrl . 'partner_modules.php?lang=' . LANGUAGE_ID) ?>"><?= AdminPage::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_LINK_MODULES')) ?></a>
	</div>
</div>
