<?php
/**
 * Качество изображений инфоблока: проверка (dry-run) через AJAX — таблица метрик и вердиктов.
 * Обработка (очередь + агент) добавляется на следующих этапах; сейчас файлы не изменяются.
 * Открывается как /bitrix/admin/abcwww_imageimport_quality.php (заглушка из install/admin).
 */

use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Quality\Detector;
use Abcwww\Imageimport\Quality\IblockImageScanner;
use Abcwww\Imageimport\Quality\QualityException;
use Abcwww\Imageimport\Quality\QualityVerdict;
use Abcwww\Imageimport\Ui\AdminPage;
use Bitrix\Main\Application;
use Bitrix\Main\Localization\Loc;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

// пролог модуля задаёт ADMIN_MODULE_NAME (кнопка «Настройки» на панели ведёт к настройкам модуля)
$moduleProlog = getLocalPath('modules/abcwww.imageimport/prolog.php');
if (is_string($moduleProlog) && $moduleProlog !== '') {
	require_once $_SERVER['DOCUMENT_ROOT'] . $moduleProlog;
}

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
$languageId = (string)LANGUAGE_ID;

/**
 * Человекочитаемое описание проблемы метрики: что не так и против какого порога.
 * @param array<string, float|int> $metrics
 */
function abcwwwQualityProblemText(string $metric, array $metrics, \Abcwww\Imageimport\Quality\QualityThresholds $t, array $labels): string
{
	switch ($metric) {
		case 'sharpness':
			if ($metrics['sharpness'] < $t->sharpnessReject) {
				return $labels['sharpness'] . ': ' . $metrics['sharpness'] . ' — расфокус без деталей (< ' . $t->sharpnessReject . ')';
			}
			return $labels['sharpness'] . ': ' . $metrics['sharpness'] . ' (< ' . ($metrics['sharpness'] < $t->sharpnessFix ? $t->sharpnessFix : $t->sharpnessOk) . ')';
		case 'noise':
			return $labels['noise'] . ': ' . $metrics['noise'] . ' (> ' . ($metrics['noise'] > $t->noiseFix ? $t->noiseFix : $t->noiseOk) . ')';
		case 'exposure':
			$pct = round((float)$metrics['exposure'] * 100, 1);
			$limit = round(((float)$metrics['exposure'] > $t->clippedFix ? $t->clippedFix : $t->clippedOk) * 100, 1);
			return $labels['exposure'] . ': ' . $pct . '% (> ' . $limit . '%)';
		case 'contrast':
			return $labels['contrast'] . ': ' . $metrics['contrast'] . ' (< ' . ($metrics['contrast'] < $t->contrastFix ? $t->contrastFix : $t->contrastOk) . ')';
		case 'width':
			return $labels['width'] . ': ' . $metrics['width'] . '×' . $metrics['height'] . ' (< ' . $t->minWidth . ')';
	}
	return $metric;
}

// ============================== AJAX-проверка ==============================
if ((string)$request->getPost('action') === 'check' && (string)$request->getPost('ajax') === 'Y') {
	$response = ['errors' => [], 'stat' => [], 'rows' => []];
	if (!check_bitrix_sessid()) {
		$response['errors'][] = (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_SESSION_EXPIRED');
		AdminPage::respondJson($response);
	}

	$iblockId = (int)$request->getPost('iblock_id');
	$sectionsIncluded = (string)$request->getPost('sections') === 'Y';
	$properties = (array)$request->getPost('properties');
	$properties = array_values(array_filter(array_map('strval', $properties), static fn($code) => $code !== ''));
	$limit = max(1, min(500, (int)$request->getPost('limit') ?: 100));

	$metricLabels = [
		'sharpness' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_METRIC_SHARPNESS'),
		'noise' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_METRIC_NOISE'),
		'exposure' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_METRIC_EXPOSURE'),
		'contrast' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_METRIC_CONTRAST'),
		'width' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_METRIC_WIDTH'),
	];
	$verdictLabels = [
		QualityVerdict::OK => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_ZONE_OK'),
		QualityVerdict::FIX_LOCAL => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_ZONE_FIX'),
		QualityVerdict::ENHANCE => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_ZONE_ENHANCE'),
		QualityVerdict::REJECTED => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_ZONE_REJECT'),
	];

	$stat = ['ok' => 0, 'fix_local' => 0, 'enhance' => 0, 'rejected' => 0, 'error' => 0];
	$rows = [];

	if ($iblockId > 0) {
		$detector = new Detector();
		$thresholds = $config->qualityThresholds();
		$images = IblockImageScanner::elementImages($iblockId, $properties, $limit);
		if ($sectionsIncluded) {
			$images = array_merge($images, IblockImageScanner::sectionImages($iblockId, $limit));
		}
		// «Максимум картинок» — общий лимит выборки: элементы и разделы делят его между собой
		if (count($images) > $limit) {
			$images = array_slice($images, 0, $limit);
		}
		foreach ($images as $image) {
			$owner = $image->elementId > 0
				? $image->title . ' [' . $image->elementId . ']'
				: ($image->sectionId > 0 ? $image->title . ' [раздел ' . $image->sectionId . ']' : $image->title);
			try {
				$metrics = $detector->analyze($image->fileId);
				$verdict = $detector->decide($metrics, $thresholds);
			} catch (QualityException $e) {
				$stat['error']++;
				$rows[] = [
					'title' => $owner,
					'field' => $image->field,
					'verdict' => 'error',
					'verdict_label' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_COL_ERROR'),
					'problems' => [],
					'metrics_text' => '',
					'error' => $e->getMessage(),
				];
				continue;
			}
			$stat[$verdict->zone]++;
			$m = $metrics->toArray();
			$m['exposure'] = round($metrics->clipped * 100, 1); // в таблице показываем проценты, а не долю
			$problems = [];
			foreach ($verdict->problems as $metric) {
				$problems[] = abcwwwQualityProblemText($metric, $m, $thresholds, $metricLabels);
			}
			$rows[] = [
				'title' => $owner,
				'field' => $image->field,
				'verdict' => $verdict->zone,
				'verdict_label' => $verdictLabels[$verdict->zone] ?? $verdict->zone,
				'problems' => $problems,
				'metrics_text' =>
					$metricLabels['sharpness'] . ': ' . $m['sharpness'] . '; '
					. $metricLabels['noise'] . ': ' . $m['noise'] . '; '
					. $metricLabels['exposure'] . ': ' . $m['exposure'] . '; '
					. $metricLabels['contrast'] . ': ' . $m['contrast'] . '; '
					. $m['width'] . '×' . $m['height'],
				'error' => '',
			];
		}
	}

	$response['stat'] = $stat;
	$response['rows'] = $rows;
	$response['verdict_labels'] = $verdictLabels;
	$response['stat_labels'] = [
		'ok' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_ZONE_OK'),
		'fix_local' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_ZONE_FIX'),
		'enhance' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_ZONE_ENHANCE'),
		'rejected' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_ZONE_REJECT'),
		'error' => Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_COL_ERROR'),
	];
	AdminPage::respondJson($response);
}

// ============================== Страница ==============================
$iblockList = IblockImageScanner::iblockList();
$iblockId = (int)$request->get('iblock_id');
if ($iblockId === 0 && $iblockList !== []) {
	$iblockId = (int)$iblockList[0]['ID'];
}
$fileProperties = $iblockId > 0 ? IblockImageScanner::fileProperties($iblockId) : [];

$APPLICATION->SetTitle(Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_TITLE'));
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
?>

<style><?= AdminPage::styles() ?></style>
<style>
	.abcwii-quality td.num{text-align:right;white-space:nowrap;}
	.abcwii-quality .zone-ok{color:#2e7d32;}
	.abcwii-quality .zone-fix_local{color:#b26a00;}
	.abcwii-quality .zone-enhance{color:#1565c0;}
	.abcwii-quality .zone-rejected{color:#c62828;}
	.abcwii-quality .zone-error{color:#c62828;}
	.abcwii-quality .metrics{font-size:11px;color:#666;white-space:nowrap;}
	.abcwii-quality ul.abcwii-problems{margin:0;padding-left:14px;font-size:11px;color:#444;}
	.abcwii-quality .abcwii-quality-filter{margin:0 0 10px;}
</style>

<div class="abcwii-wrap abcwii-quality">
	<div class="abcwii-box">
		<h3><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_TITLE') ?></h3>

		<div class="abcwii-error" id="abcwii-quality-errors" style="display:none"></div>

		<form method="get" id="abcwii-quality-form" onsubmit="return false;">
			<?= bitrix_sessid_post() ?>
			<div class="abcwii-row">
				<label><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_IBLOCK') ?>
					<select name="iblock_id" id="abcwii-quality-iblock">
						<?php foreach ($iblockList as $item): ?>
							<option value="<?= (int)$item['ID'] ?>"<?= $item['ID'] === $iblockId ? ' selected' : '' ?>>
								<?= AdminPage::escape($item['NAME']) ?> [<?= (int)$item['ID'] ?>]
							</option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_LIMIT') ?>
					<input type="number" name="limit" value="100" min="1" max="500" style="width:80px"></label>
				<label><?= AdminPage::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_SECTIONS')) ?>
					<input type="checkbox" name="sections" value="Y"></label>
			</div>
			<div class="abcwii-row">
				<fieldset class="abcwii-group" style="margin:0;">
					<legend><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_PROPERTIES') ?></legend>
					<div id="abcwii-quality-properties">
						<?php if ($fileProperties === []): ?>
							<span class="abcwii-hint"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_NO_PROPERTIES') ?></span>
						<?php else: ?>
							<?php foreach ($fileProperties as $property): ?>
								<label style="margin-right:16px;">
									<input type="checkbox" name="properties[]" value="<?= AdminPage::escape($property['CODE']) ?>">
									<?= AdminPage::escape($property['NAME']) ?> (<?= AdminPage::escape($property['CODE']) ?><?= $property['MULTIPLE'] === 'Y' ? ', множ.' : '' ?>)
								</label>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
				</fieldset>
			</div>
			<div class="abcwii-actions">
				<input type="submit" class="adm-btn-save" id="abcwii-quality-check" value="<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_CHECK') ?>">
				<span class="abcwii-hint"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_CHECK_HINT') ?></span>
			</div>
		</form>
	</div>

	<div class="abcwii-box abcwii-loading-host" id="abcwii-quality-results-box" style="display:none">
		<h3><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_RESULTS') ?></h3>
		<div class="abcwii-row abcwii-hint" id="abcwii-quality-stat"></div>
		<div class="abcwii-row abcwii-quality-filter" id="abcwii-quality-filter-row" style="display:none">
			<label><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_FILTER') ?>
				<select id="abcwii-quality-filter">
					<?php foreach ([
						'' => 'ABCWWW_IMAGEIMPORT_QUALITY_FILTER_ALL',
						'ok' => 'ABCWWW_IMAGEIMPORT_QUALITY_ZONE_OK',
						'fix_local' => 'ABCWWW_IMAGEIMPORT_QUALITY_ZONE_FIX',
						'enhance' => 'ABCWWW_IMAGEIMPORT_QUALITY_ZONE_ENHANCE',
						'rejected' => 'ABCWWW_IMAGEIMPORT_QUALITY_ZONE_REJECT',
						'error' => 'ABCWWW_IMAGEIMPORT_QUALITY_COL_ERROR',
					] as $value => $langKey): ?>
						<option value="<?= $value ?>"><?= Loc::getMessage($langKey) ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
		<table class="abcwii-table">
			<thead>
			<tr>
				<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_COL_ELEMENT') ?></th>
				<th style="width:14%"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_COL_FIELD') ?></th>
				<th style="width:12%"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_COL_VERDICT') ?></th>
				<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_COL_METRICS') ?></th>
				<th><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_COL_PROBLEMS') ?></th>
			</tr>
			</thead>
			<tbody id="abcwii-quality-results"></tbody>
		</table>
		<div class="abcwii-notice" id="abcwii-quality-empty" style="display:none">
			<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_EMPTY') ?>
		</div>
		<div id="abcwii-quality-loading" class="abcwii-loading-overlay">
			<span class="abcwii-loading-spinner"></span>
			<span class="abcwii-loading-text"><?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_WAITING') ?></span>
		</div>
	</div>
</div>

<script>
window.ABCWII_QUALITY = {
	endpoint: 'abcwww_imageimport_quality.php?lang=<?= $languageId ?>',
	sessid: '<?= bitrix_sessid() ?>',
	waiting: '<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_WAITING') ?>',
	statTitle: '<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_STAT') ?>',
	emptyNote: '<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_EMPTY') ?>',
	filterEmpty: '<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_FILTER_EMPTY') ?>',
	errorPrefix: '<?= Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_AJAX_ERROR') ?>'
};
</script>
<script>
(function () {
	var form = document.getElementById('abcwii-quality-form');
	var resultsBox = document.getElementById('abcwii-quality-results-box');
	var resultsBody = document.getElementById('abcwii-quality-results');
	var statLine = document.getElementById('abcwii-quality-stat');
	var emptyNote = document.getElementById('abcwii-quality-empty');
	var errorsBox = document.getElementById('abcwii-quality-errors');
	var loading = document.getElementById('abcwii-quality-loading');
	var filterRow = document.getElementById('abcwii-quality-filter-row');
	var filterSelect = document.getElementById('abcwii-quality-filter');
	var checkBtn = document.getElementById('abcwii-quality-check');
	var busy = false;
	var lastData = null;   // последние полученные результаты — для пересчёта фильтра без запроса

	/** Сброс результатов предыдущей проверки: любая смена настроек или новый запуск. */
	function resetResults() {
		lastData = null;
		filterSelect.value = '';
		filterRow.style.display = 'none';
		resultsBody.innerHTML = '';
		statLine.innerHTML = '';
		emptyNote.style.display = 'none';
		errorsBox.style.display = 'none';
		errorsBox.innerHTML = '';
	}

	function showErrors(messages) {
		errorsBox.innerHTML = messages.map(function (m) {
			var div = document.createElement('div');
			div.textContent = m;
			return div.innerHTML;
		}).join('<br>');
		errorsBox.style.display = messages.length ? '' : 'none';
	}

	function cell(text, className) {
		var td = document.createElement('td');
		if (className) { td.className = className; }
		td.textContent = text;
		return td;
	}

	function renderProblems(td, problems) {
		if (!problems || !problems.length) {
			td.textContent = '—';
			return;
		}
		var ul = document.createElement('ul');
		ul.className = 'abcwii-problems';
		problems.forEach(function (p) {
			var li = document.createElement('li');
			li.textContent = p;
			ul.appendChild(li);
		});
		td.appendChild(ul);
	}

	/** Отрисовка строк с учётом выбранного фильтра вердикта. */
	function renderRows() {
		var filter = filterSelect.value;
		resultsBody.innerHTML = '';
		var shown = 0;
		(lastData.rows || []).forEach(function (row) {
			if (filter !== '' && row.verdict !== filter) { return; }
			var tr = document.createElement('tr');
			tr.appendChild(cell(row.title));
			tr.appendChild(cell(row.field));
			tr.appendChild(cell(row.verdict_label, 'zone-' + row.verdict));
			tr.appendChild(cell(row.metrics_text, 'metrics'));
			var problemsTd = document.createElement('td');
			renderProblems(problemsTd, row.problems);
			tr.appendChild(problemsTd);
			if (row.error) {
				tr.appendChild(document.createElement('td')).textContent = row.error;
			}
			resultsBody.appendChild(tr);
			shown++;
		});
		// пустой фильтр-выборка: показываем уведомление вместо пустой таблицы
		emptyNote.style.display = shown === 0 ? '' : 'none';
		if (shown === 0) {
			emptyNote.textContent = window.ABCWII_QUALITY.filterEmpty;
		}
	}

	function render(data) {
		resetResults();
		var cfg = window.ABCWII_QUALITY;
		if (data.errors && data.errors.length) {
			showErrors(data.errors);
			return;
		}
		resultsBox.style.display = '';
		if (!data.rows || !data.rows.length) {
			emptyNote.textContent = cfg.emptyNote;
			emptyNote.style.display = '';
			return;
		}
		var parts = [];
		Object.keys(data.stat_labels).forEach(function (key) {
			parts.push(data.stat_labels[key] + ' — ' + (data.stat[key] || 0));
		});
		statLine.textContent = cfg.statTitle + ': ' + parts.join(', ');
		lastData = data;
		// фильтр показываем, только если в выборке есть хотя бы два разных вердикта
		var zones = {};
		data.rows.forEach(function (row) { zones[row.verdict] = true; });
		if (Object.keys(zones).length > 1) {
			filterRow.style.display = '';
		}
		renderRows();
	}

	function setLoading(on) {
		loading.classList.toggle('abcwii-loading-on', on);
		checkBtn.disabled = on;
	}

	function check() {
		if (busy) { return; }
		busy = true;
		resetResults();                       // новый запуск: предыдущие результаты не показываем
		setLoading(true);                     // заглушка поверх области результатов
		resultsBox.style.display = '';
		statLine.textContent = window.ABCWII_QUALITY.waiting;

		var data = new FormData(form);
		data.set('action', 'check');
		data.set('ajax', 'Y');
		if (!data.get('sessid')) { data.set('sessid', window.ABCWII_QUALITY.sessid); }

		fetch(window.ABCWII_QUALITY.endpoint, {
			method: 'POST',
			body: new URLSearchParams(data),
			credentials: 'same-origin'
		}).then(function (response) {
			return response.json();
		}).then(function (json) {
			render(json);
		}).catch(function (e) {
			resetResults();
			showErrors([window.ABCWII_QUALITY.errorPrefix + ' ' + e]);
		}).finally(function () {
			busy = false;
			setLoading(false);
		});
	}

	checkBtn.addEventListener('click', check);
	filterSelect.addEventListener('change', function () {
		if (lastData) { renderRows(); }
	});

	// любая смена настроек (инфоблок, лимит, разделы, свойства) сбрасывает результаты
	form.addEventListener('change', resetResults);
})();
</script>

<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
