<?php
/**
 * Страница импорта фото: форма нового запуска, обработка порциями через AJAX, результаты.
 * С параметром SESSION_ID показывает итоги прошлого запуска и позволяет его продолжить.
 *
 * Доступна в админке как /bitrix/admin/abcwww_imageimport.php (файл-заглушка ставится из install/admin).
 */

use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Controller\AdminController;
use Abcwww\Imageimport\Service\Ai\AiProviderFactory;
use Abcwww\Imageimport\ServiceFactory;
use Abcwww\Imageimport\Ui\AdminPage;
use Bitrix\Main\Application;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Web\Json;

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
$controller = new AdminController($service, (int)CurrentUser::get()->getId());

// ============================== AJAX-действия и CSV ==============================
$action = (string)$request->getPost('action');
if ($action === '' && (string)$request->get('action') === 'csv') {
	$action = 'csv';
}

if ($action !== '') {
	if (!check_bitrix_sessid()) {
		AdminPage::respondJson(['error' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_SESSION_EXPIRED')]);
	}
	@set_time_limit(0);

	if ($action === 'csv') {
		// выгрузка идёт по ссылке, поэтому защищена тем же sessid, что и остальные действия
		ob_start();
		try {
			$csv = $service->buildCsv((int)$request->get('session'));
		} catch (\Throwable $e) {
			$csv = null;
			$csvError = $e->getMessage();
		} finally {
			ob_end_clean();
		}
		if ($csv === null) {
			AdminPage::respondJson(['error' => (string)($csvError ?? '')]);
		}
		AdminPage::download($csv, 'imageimport_' . (int)$request->get('session') . '_' . date('Ymd_His') . '.csv', 'text/csv; charset=UTF-8');
	}

	$upload = $request->getFile('listfile');
	$files = is_array($upload) && $upload !== [] ? ['listfile' => $upload] : (array)($_FILES['listfile'] ?? []);
	AdminPage::respondJson(AdminPage::handleAction($controller, $action, (array)($_POST ?? []), $files));
}

// ============================== Страница ==============================
$APPLICATION->SetTitle(Loc::getMessage('ABCWWW_IMAGEIMPORT_TITLE'));
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

$defaults = $config->defaultImportOptions();
$viewSession = (int)$request->get('SESSION_ID');
$jsConfig = [
	'sessidQuery' => bitrix_sessid_get(),
	'lang' => (string)LANGUAGE_ID,
	'sessionId' => $viewSession,
	'autoResume' => $viewSession > 0 && (string)$request->get('resume') === 'Y',
	'protectMinutes' => $config->cleanupProtectMinutes(),
	'messages' => [
		'counter' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_COUNTER'),
		'rowsCaption' => Loc::getMessage('ABCWWW_IMAGEIMPORT_ROWS_CAPTION'),
		'statLine' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_STAT'),
		'noticesTitle' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_NOTICES'),
		'chooseFile' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_CHOOSE_FILE'),
		'ajaxError' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_AJAX_ERROR'),
		'notJson' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_NOT_JSON'),
		'sessionTitle' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_SESSION_TITLE'),
		'sessionDetails' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_SESSION_DETAILS'),
		'confirmCleanup' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_CONFIRM_CLEANUP'),
		'confirmRetry' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_CONFIRM_RETRY'),
		'wait' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_WAIT'),
		'cleanupDone' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_CLEANUP_DONE'),
		'stuck' => Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_STUCK'),
	],
];

/** Чекбокс со скрытым нулём: сервер всегда получает явное «0» или «1», даже когда галка снята. */
$checkBox = static function (string $name, bool $checked, string $id = ''): string {
	$idAttribute = $id !== '' ? ' id="' . AdminPage::escape($id) . '"' : '';
	return '<input type="hidden" name="' . $name . '" value="0">'
		. '<input type="checkbox" name="' . $name . '" value="1"' . $idAttribute . ($checked ? ' checked' : '') . '>';
};

$historyUrl = 'abcwww_imageimport_sessions.php?lang=' . (string)LANGUAGE_ID;
$settingsUrl = '/bitrix/admin/settings.php?mid=' . urlencode('abcwww.imageimport') . '&lang=' . (string)LANGUAGE_ID;
?>

<style><?= AdminPage::styles() ?></style>

<div class="abcwii-wrap">

	<div class="abcwii-box" id="abcwii-form-box">
		<h3><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_FORM_TITLE') ?></h3>
		<form id="abcwii-form" enctype="multipart/form-data">
			<?= bitrix_sessid_post() ?>
			<div class="abcwii-row">
				<input type="file" name="listfile" accept=".xlsx,.csv" required>
			</div>
			<div class="abcwii-row">
				<label><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_MIN_WIDTH') ?>
					<input type="number" name="minWidth" value="<?= (int)$defaults->minWidth ?>" min="1" style="width:80px"></label>
			</div>

			<fieldset class="abcwii-group">
				<legend><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_DESTINATION_LEGEND') ?></legend>
				<div class="abcwii-row">
					<label><?= $checkBox('toPreview', $defaults->toPreview, 'abcwii-to-preview') ?> <?= Loc::getMessage('ABCWWW_IMAGEIMPORT_TO_PREVIEW') ?></label>
					<label><?= $checkBox('toDetail', $defaults->toDetail, 'abcwii-to-detail') ?> <?= Loc::getMessage('ABCWWW_IMAGEIMPORT_TO_DETAIL') ?></label>
				</div>
				<div class="abcwii-row" id="abcwii-main-options">
					<label><?= $checkBox('mainOnlyEmpty', false) ?> <?= Loc::getMessage('ABCWWW_IMAGEIMPORT_MAIN_ONLY_EMPTY') ?></label>
					<label><?= $checkBox('skipMainFilled', false) ?> <?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SKIP_MAIN_FILLED') ?></label>
				</div>
				<div class="abcwii-row abcwii-gap">
					<label><?= $checkBox('toProperty', $defaults->toProperty, 'abcwii-to-property') ?> <?= Loc::getMessage('ABCWWW_IMAGEIMPORT_TO_PROPERTY') ?>
						<input type="text" name="propertyCode" id="abcwii-property" value="<?= AdminPage::escape($defaults->propertyCode) ?>" size="14"></label>
				</div>
				<div class="abcwii-row" id="abcwii-property-options">
					<label><?= $checkBox('skipPropertyFilled', false) ?> <?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SKIP_PROPERTY_FILLED') ?></label>
				</div>
			</fieldset>

			<fieldset class="abcwii-group">
				<legend><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_MODE_LEGEND') ?></legend>
				<div class="abcwii-row">
					<label><?= $checkBox('dryRun', $defaults->dryRun) ?> <?= Loc::getMessage('ABCWWW_IMAGEIMPORT_DRY_RUN') ?></label>
					<label><?= $checkBox('aiCheck', false, 'abcwii-ai-check') ?> <?= Loc::getMessage('ABCWWW_IMAGEIMPORT_AI_CHECK') ?> (<?= AdminPage::escape(AiProviderFactory::getProviderTitles()[$config->aiProviderCode()] ?? '') ?>)</label>
				</div>
				<div class="abcwii-row" id="abcwii-ssl-row" style="display:none">
					<label><?= $checkBox('sslInsecure', false) ?> <?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SSL_INSECURE') ?></label>
				</div>
			</fieldset>

			<div class="abcwii-actions">
				<input type="submit" class="adm-btn-save" id="abcwii-submit" value="<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SUBMIT') ?>">
				<input type="button" class="adm-btn" id="abcwii-cleanup" value="<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_CLEANUP') ?>">
				<span class="abcwii-hint"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_CLEANUP_HINT') ?></span>
			</div>
			<div class="abcwii-notice" id="abcwii-form-notices"></div>
		</form>
	</div>

	<div class="abcwii-box abcwii-loading-host" id="abcwii-progress-box" style="display:none">
		<div id="abcwii-session-head"></div>
		<h3><span id="abcwii-progress-caption"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_PROGRESS_CAPTION') ?></span> — <span id="abcwii-counter"></span></h3>
		<div class="abcwii-progress"><div id="abcwii-bar"></div></div>
		<div class="abcwii-stat" id="abcwii-stat"></div>
		<div class="abcwii-row" id="abcwii-filter-row" style="display:none">
			<label><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SHOW') ?>
				<select id="abcwii-filter">
					<option value=""><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_FILTER_ALL') ?></option>
					<?php foreach ($service->itemStatuses() as $itemStatus): ?>
						<option value="<?= AdminPage::escape($itemStatus) ?>"><?= AdminPage::escape($itemStatus) ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
		<table class="abcwii-results" id="abcwii-results">
			<thead>
			<tr>
				<th style="width:80px"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_COL_ID') ?></th>
				<th style="width:30%"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_COL_URL') ?></th>
				<th style="width:110px"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_COL_STATUS') ?></th>
				<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_COL_REASON') ?></th>
			</tr>
			</thead>
			<tbody></tbody>
		</table>
		<div class="abcwii-notice" id="abcwii-session-notices"></div>
		<div class="abcwii-actions" id="abcwii-done" style="display:none">
			<a id="abcwii-report" class="adm-btn" href="#"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_CSV') ?></a>
			<input type="button" class="adm-btn" id="abcwii-resume" value="<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_RESUME') ?>" style="display:none">
			<input type="button" class="adm-btn" id="abcwii-retry" value="<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_RETRY') ?>" style="display:none">
			<a class="adm-btn" id="abcwii-new" href="<?= AdminPage::escape('abcwww_imageimport.php?lang=' . (string)LANGUAGE_ID) ?>" style="display:none"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_NEW_IMPORT') ?></a>
			<a class="adm-btn" href="<?= AdminPage::escape($historyUrl) ?>"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_HISTORY') ?></a>
		</div>
		<div id="abcwii-loading" class="abcwii-loading-overlay">
			<span class="abcwii-loading-spinner"></span>
			<span class="abcwii-loading-text"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_LOADING') ?></span>
		</div>
	</div>

	<div class="abcwii-box abcwii-settings-link">
		<span class="abcwii-hint"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SETTINGS_LINK_HINT') ?></span>
		<a href="<?= AdminPage::escape($settingsUrl) ?>"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_SETTINGS_LINK') ?></a>
	</div>

</div>

<script>
window.ABCWII_CONFIG = <?= Json::encode($jsConfig, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script>
(function () {
	'use strict';

	var CFG = window.ABCWII_CONFIG;
	var M = CFG.messages;

	var form = document.getElementById('abcwii-form');
	var formBox = document.getElementById('abcwii-form-box');
	var formNotices = document.getElementById('abcwii-form-notices');
	var sessionNotices = document.getElementById('abcwii-session-notices');
	var progressBox = document.getElementById('abcwii-progress-box');
	var sessionHead = document.getElementById('abcwii-session-head');
	var progressCaption = document.getElementById('abcwii-progress-caption');
	var bar = document.getElementById('abcwii-bar');
	var counter = document.getElementById('abcwii-counter');
	var statLine = document.getElementById('abcwii-stat');
	var resultsTable = document.getElementById('abcwii-results');
	var tbody = resultsTable.querySelector('tbody');
	var filterRow = document.getElementById('abcwii-filter-row');
	var filter = document.getElementById('abcwii-filter');
	var doneBox = document.getElementById('abcwii-done');
	var reportLink = document.getElementById('abcwii-report');
	var resumeButton = document.getElementById('abcwii-resume');
	var retryButton = document.getElementById('abcwii-retry');
	var newLink = document.getElementById('abcwii-new');
	var cleanupButton = document.getElementById('abcwii-cleanup');
	var submitButton = document.getElementById('abcwii-submit');

	var sessidParts = String(CFG.sessidQuery).split('=');
	var sessidName = sessidParts.shift();
	var sessidValue = sessidParts.join('=');

	var session = CFG.sessionId || 0;
	var processing = false;
	var rowElements = {};          // itemId => <tr>, чтобы обновлять уже показанные строки

	function fill(text, values) {
		return String(text).replace(/\{(\w+)\}/g, function (match, key) {
			return values[key] !== undefined ? values[key] : match;
		});
	}

	function wait(milliseconds) {
		return new Promise(function (resolve) { setTimeout(resolve, milliseconds); });
	}

	/** POST к этой же странице; возвращает разобранный JSON или кидает ошибку с понятным текстом. */
	function post(data, withForm) {
		var body = withForm ? new FormData(form) : new FormData();
		Object.keys(data).forEach(function (key) { body.append(key, data[key]); });
		body.append(sessidName, sessidValue);
		return fetch(location.pathname + '?lang=' + encodeURIComponent(CFG.lang), {method: 'POST', body: body, credentials: 'same-origin'})
			.then(function (response) {
				return response.text().then(function (text) {
					try {
						return JSON.parse(text);
					} catch (e) {
						// сервер вернул HTML (ошибка PHP, разлогин) — показываем заголовок, а не «Unexpected token»
						var title = text.match(/<title>([^<]*)<\/title>/i);
						throw new Error(fill(M.notJson, {title: title ? ': ' + title[1] : ''}));
					}
				});
			});
	}

	function setBusy(busy) {
		processing = busy;
		// заглушка поверх блока прогресса/результатов — как на странице «Качество изображений»
		var loading = document.getElementById('abcwii-loading');
		if (loading) {
			loading.classList.toggle('abcwii-loading-on', busy);
		}
		[submitButton, resumeButton, retryButton, cleanupButton].forEach(function (button) {
			button.disabled = busy;
		});
		filter.disabled = busy;
	}

	function fail(error) {
		setBusy(false);
		alert(fill(M.ajaxError, {message: error && error.message ? error.message : String(error)}));
	}

	/** Показывает строки; уже показанные обновляет на месте. */
	function addRows(rows, replace) {
		if (replace) {
			tbody.innerHTML = '';
			rowElements = {};
		}
		var fragment = document.createDocumentFragment();
		var hasNew = false;
		(rows || []).forEach(function (item) {
			var tr = rowElements[item.itemId];
			if (!tr) {
				tr = document.createElement('tr');
				for (var i = 0; i < 4; i++) {
					var td = document.createElement('td');
					if (i === 1 || i === 3) {
						td.style.wordBreak = 'break-all';
					}
					tr.appendChild(td);
				}
				rowElements[item.itemId] = tr;
				fragment.appendChild(tr);
				hasNew = true;
			}
			var cells = tr.children;
			cells[0].textContent = String(item.id);
			cells[1].textContent = String(item.url);
			cells[2].textContent = String(item.status);
			cells[2].className = 'abcwii-st-' + item.status;
			cells[3].textContent = String(item.reason || '');
		});
		if (hasNew) {
			tbody.appendChild(fragment);
		}
	}

	function updateStat(stat) {
		statLine.style.display = 'block';
		statLine.innerHTML = fill(M.statLine, {
			ok: '<b class="ok">' + (stat.ok || 0) + '</b>',
			rejected: '<b class="rejected">' + (stat.rejected || 0) + '</b>',
			error: '<b class="error">' + (stat.error || 0) + '</b>',
			skip: '<b class="skip">' + (stat.skip || 0) + '</b>'
		});
	}

	function updateProgress(stat, total) {
		var processed = Math.max(0, total - (stat.pending || 0) - (stat.processing || 0));
		bar.style.width = (total > 0 ? Math.round(processed * 100 / total) : 100) + '%';
		counter.textContent = fill(M.counter, {done: processed, total: total});
	}

	function showNotices(list, element) {
		element.innerHTML = '';
		if (!list || !list.length) {
			element.style.display = 'none';
			return;
		}
		var title = document.createElement('div');
		title.textContent = M.noticesTitle;
		var items = document.createElement('ul');
		list.forEach(function (text) {
			var item = document.createElement('li');
			item.textContent = String(text);
			items.appendChild(item);
		});
		element.appendChild(title);
		element.appendChild(items);
		element.style.display = 'block';
	}

	/** Итоговый экран: отчёт и кнопки, которые имеют смысл для этого состояния. */
	function finish(stat) {
		setBusy(false);
		updateStat(stat);
		filterRow.style.display = 'block';
		doneBox.style.display = 'block';
		resumeButton.style.display = (stat.pending || 0) + (stat.processing || 0) > 0 ? '' : 'none';
		retryButton.style.display = (stat.error || 0) > 0 ? '' : 'none';
		reportLink.href = 'abcwww_imageimport.php?action=csv&session=' + session + '&lang=' + encodeURIComponent(CFG.lang) + '&' + CFG.sessidQuery;
	}

	/** Обрабатывает сессию порция за порцией, пока не закончатся строки. */
	function processNext() {
		return post({action: 'process', session: session}).then(function (resp) {
			addRows(resp.rows || [], false);
			updateStat(resp.stat || {});
			updateProgress(resp.stat || {}, resp.total || 0);
			if (resp.done) {
				finish(resp.stat || {});
				return;
			}
			if (!resp.rows || resp.rows.length === 0) {
				// взять нечего, а неотработанные строки есть — они «в работе» в другом (возможно, живом) запросе
				throw new Error(fill(M.stuck, {count: (resp.total || 0) - (resp.processed || 0)}));
			}
			return wait(200).then(processNext);
		});
	}

	function resume() {
		setBusy(true);
		post({action: 'resume', session: session}).then(function (info) {
			if (info.error) {
				throw new Error(info.error);
			}
			if (info.released === 0 && (info.stat.processing || 0) > 0 && (info.stat.pending || 0) === 0) {
				throw new Error(fill(M.stuck, {count: info.stat.processing}));
			}
			return processNext();
		}).then(function () {
			newLink.style.display = '';
		}).catch(fail);
	}

	function retry() {
		if (!confirm(M.confirmRetry)) {
			return;
		}
		setBusy(true);
		post({action: 'retryErrors', session: session}).then(function (info) {
			if (info.error) {
				throw new Error(info.error);
			}
			return processNext();
		}).catch(fail);
	}

	/** Подгружает строки сессии страницами по 500 с учётом фильтра. */
	function loadRows() {
		var offset = 0;
		var status = filter.value;
		function loadChunk() {
			return post({action: 'rows', session: session, offset: offset, limit: 500, status: status}).then(function (resp) {
				if (resp.error) {
					throw new Error(resp.error);
				}
				addRows(resp.rows || [], offset === 0);
				offset = resp.offset;
				if (!resp.done) {
					return wait(50).then(loadChunk);
				}
			});
		}
		return loadChunk();
	}

	function showSession(info) {
		var title = document.createElement('h3');
		title.textContent = fill(M.sessionTitle, {id: info.id, file: info.fileName});
		var details = document.createElement('div');
		details.className = 'abcwii-hint';
		details.textContent = fill(M.sessionDetails, {mode: info.optionsSummary, date: String(info.dateCreate).slice(0, 16)});
		sessionHead.innerHTML = '';
		sessionHead.appendChild(title);
		sessionHead.appendChild(details);
		showNotices(info.notices || [], sessionNotices);
		updateStat(info.stat || {});
		updateProgress(info.stat || {}, info.total || 0);
	}

	// --- зависимости чекбоксов: подчинённые настройки видны только у выбранного места записи ---
	var toProperty = document.getElementById('abcwii-to-property');
	var propertyCode = document.getElementById('abcwii-property');
	var toPreview = document.getElementById('abcwii-to-preview');
	var toDetail = document.getElementById('abcwii-to-detail');
	var propertyOptions = document.getElementById('abcwii-property-options');
	var mainOptions = document.getElementById('abcwii-main-options');
	var aiCheck = document.getElementById('abcwii-ai-check');
	var sslRow = document.getElementById('abcwii-ssl-row');

	function syncDependencies() {
		propertyCode.disabled = !toProperty.checked;
		propertyCode.style.opacity = toProperty.checked ? '1' : '.5';
		propertyOptions.style.display = toProperty.checked ? '' : 'none';
		mainOptions.style.display = toPreview.checked || toDetail.checked ? '' : 'none';
		sslRow.style.display = aiCheck.checked ? '' : 'none';
	}
	[toProperty, toPreview, toDetail, aiCheck].forEach(function (element) {
		element.addEventListener('change', syncDependencies);
	});
	syncDependencies();

	// --- новый импорт ---
	form.addEventListener('submit', function (event) {
		event.preventDefault();
		if (processing) {
			return;
		}
		var fileInput = form.querySelector('input[type=file]');
		if (!fileInput || !fileInput.files || !fileInput.files.length) {
			alert(fill(M.ajaxError, {message: M.chooseFile}));
			return;
		}
		setBusy(true);
		formNotices.style.display = 'none';

		post({action: 'upload'}, true).then(function (resp) {
			if (resp.error) {
				throw new Error(resp.error);
			}
			session = resp.session;
			showNotices(resp.notices || [], formNotices);
			progressBox.style.display = 'block';
			resultsTable.style.display = 'table';
			addRows([], true);   // новый запуск: сбросить таблицу прошлой сессии, а не дописывать под неё
			statLine.style.display = 'none';
			doneBox.style.display = 'none';
			filterRow.style.display = 'none';
			filter.value = '';
			bar.style.width = '0';
			newLink.style.display = '';
			counter.textContent = fill(M.counter, {done: 0, total: resp.total});
			return processNext();
		}).catch(fail);
	});

	// --- очистка каталога ---
	cleanupButton.addEventListener('click', function () {
		if (processing) {
			alert(M.wait);
			return;
		}
		if (!confirm(fill(M.confirmCleanup, {minutes: CFG.protectMinutes}))) {
			return;
		}
		setBusy(true);
		post({action: 'cleanup'}).then(function (resp) {
			setBusy(false);
			if (resp.error) {
				throw new Error(resp.error);
			}
			alert(fill(M.cleanupDone, {deleted: resp.deleted, size: resp.freedMb}));
		}).catch(fail);
	});

	resumeButton.addEventListener('click', resume);
	retryButton.addEventListener('click', retry);
	filter.addEventListener('change', function () {
		if (!processing && session) {
			setBusy(true);
			loadRows().then(function () { setBusy(false); }).catch(fail);
		}
	});

	// --- просмотр прошлой сессии (и продолжение, если в адресе resume=Y) ---
	if (session) {
		var info;
		formBox.style.display = 'none';
		progressBox.style.display = 'block';
		resultsTable.style.display = 'table';
		newLink.style.display = '';
		progressCaption.textContent = M.rowsCaption;
		setBusy(true);
		post({action: 'info', session: session}).then(function (data) {
			if (data.error) {
				throw new Error(data.error);
			}
			info = data;
			showSession(info);
			return loadRows();
		}).then(function () {
			if (CFG.autoResume) {
				return resume();
			}
			finish(info.stat || {});
		}).catch(fail);
	}
})();
</script>

<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
