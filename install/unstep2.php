<?php
/**
 * Экран завершения удаления модуля.
 */

use Bitrix\Main\Localization\Loc;

if (!check_bitrix_sessid()) {
	return;
}

Loc::loadMessages(__FILE__);

$keepData = !empty($GLOBALS['ABCWII_UNINSTALL_KEEP_DATA']);
?>

<p style="max-width:900px;">
	<?= htmlspecialchars(Loc::getMessage('ABCWWW_IMAGEIMPORT_UNINSTALL_DONE'), ENT_QUOTES, 'UTF-8') ?>
	<?= htmlspecialchars(Loc::getMessage($keepData ? 'ABCWWW_IMAGEIMPORT_UNINSTALL_DATA_KEPT' : 'ABCWWW_IMAGEIMPORT_UNINSTALL_DATA_REMOVED'), ENT_QUOTES, 'UTF-8') ?>
</p>
<p style="margin-top:16px;">
	<a class="adm-btn" href="<?= htmlspecialchars(BX_ROOT . '/admin/partner_modules.php?lang=' . LANGUAGE_ID, ENT_QUOTES, 'UTF-8') ?>">
		<?= htmlspecialchars(Loc::getMessage('ABCWWW_IMAGEIMPORT_INSTALL_LINK_MODULES'), ENT_QUOTES, 'UTF-8') ?>
	</a>
</p>
