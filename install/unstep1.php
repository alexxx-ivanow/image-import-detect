<?php
/**
 * Первый шаг удаления: спрашивает, сохранять ли данные (историю импортов, файлы, настройки).
 * Форма отправляется на ту же страницу решений со служебными полями, которых ждёт ядро:
 * uninstall=Y и step=2.
 */

use Bitrix\Main\Localization\Loc;

global $APPLICATION;

if (!check_bitrix_sessid()) {
	return;
}

Loc::loadMessages(__FILE__);
?>

<form action="<?= htmlspecialchars($APPLICATION->GetCurPage(), ENT_QUOTES, 'UTF-8') ?>" style="max-width:900px;">
	<?= bitrix_sessid_post() ?>
	<input type="hidden" name="lang" value="<?= htmlspecialchars(LANGUAGE_ID, ENT_QUOTES, 'UTF-8') ?>">
	<input type="hidden" name="id" value="abcwww.imageimport">
	<input type="hidden" name="uninstall" value="Y">
	<input type="hidden" name="step" value="2">

	<p>
		<label>
			<input type="checkbox" name="savedata" id="savedata" value="Y">
			<?= htmlspecialchars(Loc::getMessage('ABCWWW_IMAGEIMPORT_UNINSTALL_KEEP_DATA'), ENT_QUOTES, 'UTF-8') ?>
		</label>
	</p>
	<p style="font-size:12px;color:#666;">
		<?= htmlspecialchars(Loc::getMessage('ABCWWW_IMAGEIMPORT_UNINSTALL_KEEP_DATA_HINT'), ENT_QUOTES, 'UTF-8') ?>
	</p>

	<input type="submit" class="adm-btn" name="inst" value="<?= htmlspecialchars(Loc::getMessage('ABCWWW_IMAGEIMPORT_UNINSTALL_SUBMIT'), ENT_QUOTES, 'UTF-8') ?>">
	<a class="adm-btn" href="<?= htmlspecialchars(BX_ROOT . '/admin/partner_modules.php?lang=' . LANGUAGE_ID, ENT_QUOTES, 'UTF-8') ?>">
		<?= htmlspecialchars(Loc::getMessage('ABCWWW_IMAGEIMPORT_UNINSTALL_CANCEL'), ENT_QUOTES, 'UTF-8') ?>
	</a>
</form>
