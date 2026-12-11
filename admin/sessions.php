<?php
/**
 * История импортов: список запусков со счётчиками, удаление, переход к результатам и продолжение.
 * Доступна в админке как /bitrix/admin/abcwww_imageimport_sessions.php (файл-заглушка ставится из install/admin).
 */

use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Controller\AdminController;
use Abcwww\Imageimport\ServiceFactory;
use Abcwww\Imageimport\Ui\AdminPage;
use Bitrix\Main\Application;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Localization\Loc;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

// пролог модуля задаёт ADMIN_MODULE_NAME (кнопка «Настройки» на панели ведёт к настройкам модуля)
$moduleProlog = getLocalPath('modules/abcwww.imageimport/prolog.php');
if (is_string($moduleProlog) && $moduleProlog !== '') {
	require_once $_SERVER['DOCUMENT_ROOT'] . $moduleProlog;
}

// без установленного модуля классы модуля не загружаются, поэтому сообщение выводим средствами ядра
if (!\Bitrix\Main\Loader::includeModule('abcwww.imageimport')) {
	require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
	ShowError('Модуль «Импорт фото товаров» не установлен.');
	require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
	return;
}

Loc::loadMessages(__FILE__);

$config = ModuleOptions::load();
AdminPage::guardAccess($config);

$request = Application::getInstance()->getContext()->getRequest();
$service = ServiceFactory::createImportService($config);
$userId = (int)CurrentUser::get()->getId();

// ============================== удаление сессии ==============================
$deleteError = '';
if ($request->isPost() && (string)$request->getPost('action') === 'deleteSession') {
	if (!check_bitrix_sessid()) {
		$deleteError = (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_SESSION_EXPIRED');
	} else {
		$response = AdminPage::handleAction(
			new AdminController($service, $userId),
			'deleteSession',
			['session' => (int)$request->getPost('session')]
		);
		if (!empty($response['error'])) {
			$deleteError = (string)$response['error'];
		}
	}
}

// ============================== Страница ==============================
$languageId = (string)LANGUAGE_ID;
$statusFilter = (string)$request->get('filter_status');
if (!in_array($statusFilter, $service->sessionStatuses(), true)) {
	$statusFilter = '';
}
$history = $service->listSessions($statusFilter !== '' ? $statusFilter : null, max(1, (int)$request->get('page')));

$APPLICATION->SetTitle(Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_TITLE'));
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

/** Ссылка на эту же страницу с другими параметрами. */
$pageUrl = static function (array $parameters = []) use ($languageId): string {
	$parameters += ['lang' => $languageId];
	return 'abcwww_imageimport_sessions.php?' . http_build_query($parameters);
};
$importPageUrl = 'abcwww_imageimport.php?lang=' . $languageId;
?>

<style><?= AdminPage::styles() ?></style>

<div class="abcwii-wrap">
	<div class="abcwii-box">
		<h3><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_TITLE') ?></h3>

		<?php if ($deleteError !== ''): ?>
			<div class="abcwii-error"><?= AdminPage::escape($deleteError) ?></div>
		<?php endif; ?>

		<div class="abcwii-actions">
			<a class="adm-btn" href="<?= AdminPage::escape($importPageUrl) ?>"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_NEW_IMPORT') ?></a>
		</div>

		<form method="get" class="abcwii-filter">
			<input type="hidden" name="lang" value="<?= AdminPage::escape($languageId) ?>">
			<label><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_FILTER_STATUS') ?>
				<select name="filter_status">
					<option value=""><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_FILTER_ALL') ?></option>
					<?php foreach ($service->sessionStatuses() as $sessionStatus): ?>
						<option value="<?= AdminPage::escape($sessionStatus) ?>"<?= $sessionStatus === $statusFilter ? ' selected' : '' ?>>
							<?= AdminPage::escape(AdminPage::sessionStatusLabel($sessionStatus)) ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>
			<input type="submit" class="adm-btn" value="<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_FILTER_APPLY') ?>">
		</form>

		<?php if ($history['sessions'] === []): ?>
			<p><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_EMPTY') ?></p>
		<?php else: ?>
			<table class="abcwii-table">
				<thead>
				<tr>
					<th>ID</th>
					<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_DATE') ?></th>
					<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_FILE') ?></th>
					<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_USER') ?></th>
					<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_MODE') ?></th>
					<th class="num"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_TOTAL') ?></th>
					<th class="num">OK</th>
					<th class="num"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_REJECTED') ?></th>
					<th class="num"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_ERROR') ?></th>
					<th class="num"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_SKIP') ?></th>
					<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_STATUS') ?></th>
					<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_COL_ACTIONS') ?></th>
				</tr>
				</thead>
				<tbody>
				<?php foreach ($history['sessions'] as $session): ?>
					<?php
					$stat = (array)($session['stat'] ?? []);
					$unfinished = (int)($stat['pending'] ?? 0) + (int)($stat['processing'] ?? 0);
					$openUrl = 'abcwww_imageimport.php?' . http_build_query(['SESSION_ID' => (int)$session['id'], 'lang' => $languageId]);
					$csvUrl = 'abcwww_imageimport.php?' . http_build_query(['action' => 'csv', 'session' => (int)$session['id'], 'lang' => $languageId]) . '&' . bitrix_sessid_get();
					?>
					<tr>
						<td><?= (int)$session['id'] ?></td>
						<td style="white-space:nowrap"><?= AdminPage::escape(AdminPage::formatDate((string)$session['dateCreate'])) ?></td>
						<td><?= AdminPage::escape($session['fileName']) ?></td>
						<td><?= AdminPage::escape($session['userName']) ?></td>
						<td><?= AdminPage::escape($session['mode']) ?></td>
						<td class="num"><?= (int)$session['total'] ?></td>
						<td class="num"><?= (int)($stat['ok'] ?? 0) ?></td>
						<td class="num"><?= (int)($stat['rejected'] ?? 0) ?></td>
						<td class="num"><?= (int)($stat['error'] ?? 0) ?></td>
						<td class="num"><?= (int)($stat['skip'] ?? 0) ?></td>
						<td><?= AdminPage::escape(AdminPage::sessionStatusLabel((string)$session['status'])) ?></td>
						<td style="white-space:nowrap">
							<a class="adm-btn" href="<?= AdminPage::escape($openUrl) ?>"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_OPEN') ?></a>
							<?php if ($unfinished > 0): ?>
								<a class="adm-btn" href="<?= AdminPage::escape($openUrl . '&resume=Y') ?>"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_RESUME') ?></a>
							<?php endif; ?>
							<a class="adm-btn" href="<?= AdminPage::escape($csvUrl) ?>"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_CSV') ?></a>
							<form method="post" action="<?= AdminPage::escape($pageUrl(['filter_status' => $statusFilter !== '' ? $statusFilter : null, 'page' => $history['page']])) ?>" style="display:inline">
								<input type="hidden" name="action" value="deleteSession">
								<input type="hidden" name="session" value="<?= (int)$session['id'] ?>">
								<?= bitrix_sessid_post() ?>
								<input type="submit" class="adm-btn" value="<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_DELETE') ?>" data-confirm="<?= AdminPage::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_CONFIRM_DELETE')) ?>">
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ($history['pages'] > 1): ?>
				<div class="abcwii-pager">
					<?php for ($pageNumber = 1; $pageNumber <= $history['pages']; $pageNumber++): ?>
						<?php if ($pageNumber === $history['page']): ?>
							<strong><?= $pageNumber ?></strong>
						<?php else: ?>
							<a href="<?= AdminPage::escape($pageUrl(['filter_status' => $statusFilter !== '' ? $statusFilter : null, 'page' => $pageNumber])) ?>"><?= $pageNumber ?></a>
						<?php endif; ?>
					<?php endfor; ?>
					<span>(<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SESSIONS_TOTAL') ?>: <?= (int)$history['total'] ?>)</span>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>

<script>
document.querySelectorAll('[data-confirm]').forEach(function (element) {
	element.addEventListener('click', function (event) {
		if (!window.confirm(element.getAttribute('data-confirm'))) {
			event.preventDefault();
		}
	});
});
</script>

<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
