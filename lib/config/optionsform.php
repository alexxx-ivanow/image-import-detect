<?php
namespace Abcwww\Imageimport\Config;

use Abcwww\Imageimport\Service\Ai\AiProviderFactory;
use Abcwww\Imageimport\Service\Ai\Http\ProxyOptions;
use Abcwww\Imageimport\Ui\AdminPage;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

/**
 * Форма настроек модуля: разбор запроса, валидация, сохранение и вывод.
 * Используется файлом options.php, который Битрикс показывает на странице настроек модуля.
 */
final class OptionsForm
{
	/** Текстовые настройки. */
	private const TEXT_FIELDS = [
		'default_property_code', 'tesseract_path', 'tesseract_langs', 'wm_regex', 'ai_provider',
		'quality_genapi_model',
		'ai_proxy_type', 'ai_proxy_host', 'ai_proxy_port', 'ai_proxy_user', 'ai_proxy_password',
		'gigachat_key', 'gigachat_model', 'gigachat_scope', 'gigachat_auth_url', 'gigachat_base_url', 'gigachat_ca_bundle',
		'openai_key', 'openai_model', 'openai_base_url',
		'anthropic_key', 'anthropic_model', 'anthropic_base_url',
		'storage_dir',
	];

	/** Числовые настройки: имя => [минимум, максимум]. */
	private const INT_FIELDS = [
		'default_min_width' => [1, 100000],
		'jpeg_quality' => [40, 100],
		'max_file_size_mb' => [1, 512],
		'download_timeout' => [5, 600],
		'batch_size' => [1, 50],
		'trim_bg_tol' => [0, 255],
		'trim_min_margin_pct' => [0, 50],
		'trim_padding_pct' => [0, 50],
		'ai_timeout' => [5, 600],
		'cleanup_protect_minutes' => [0, 1440],
		'quality_sharpness_ok' => [1, 100000],
		'quality_sharpness_fix' => [1, 100000],
		'quality_sharpness_reject' => [1, 100000],
		'quality_noise_ok' => [0, 255],
		'quality_noise_fix' => [0, 255],
		'quality_clipped_ok_pct' => [0, 100],
		'quality_clipped_fix_pct' => [0, 100],
		'quality_contrast_ok' => [0, 255],
		'quality_contrast_fix' => [0, 255],
		'quality_min_width' => [1, 100000],
		'quality_genapi_scale' => [2, 4],
		'quality_genapi_timeout' => [60, 120],
	];

	/** Настройки «да/нет» (Y/N). */
	private const FLAG_FIELDS = [
		'default_to_preview', 'default_to_detail', 'default_to_property', 'default_dry_run',
		'ocr_enabled', 'ocr_deep', 'ai_enabled', 'ai_proxy_enabled', 'quality_genapi_face',
	];

	/** Секреты: показываются в поле типа password. */
	private const SECRET_FIELDS = ['gigachat_key', 'openai_key', 'anthropic_key', 'ai_proxy_password', 'quality_genapi_key'];

	/**
	 * Группы, которые не имеет смысла выбирать для доступа:
	 * 1 — «Администраторы» (доступ есть и так), 2 — «Все пользователи», в том числе неавторизованные.
	 */
	private const EXCLUDED_GROUPS = [1, 2];

	/** @var array<string, string> */
	private array $values;
	private string $message = '';
	private bool $messageIsError = false;
	private bool $justSaved = false;

	/** @param array<string, string> $values */
	public function __construct(array $values)
	{
		$this->values = array_merge(ModuleOptions::defaults(), array_filter($values, static fn($value) => $value !== null));
	}

	/**
	 * Обрабатывает сохранение формы (если оно было) и возвращает форму с актуальными значениями.
	 * Успешное сохранение страница завершает редиректом (см. isJustSaved), поэтому сообщение
	 * «сохранено» приходит с этим же редиректом в параметре saved.
	 */
	public static function handleRequest(): self
	{
		$request = Context::getCurrent()->getRequest();
		$form = new self(ModuleOptions::load()->values());

		$isSubmit = $request->isPost()
			&& ($request->getPost('save') !== null || $request->getPost('diag') !== null);
		if (!$isSubmit) {
			if (!$request->isPost() && (string)$request->get('saved') === 'Y') {
				$form->message = (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_SAVED');
			}
			return $form;
		}
		if (!check_bitrix_sessid()) {
			$form->message = (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_JS_SESSION_EXPIRED');
			$form->messageIsError = true;
			return $form;
		}

		$submitted = self::collectSubmitted($request);
		$error = self::validate($submitted);
		if ($error !== null) {
			$form = new self($submitted);              // показываем то, что ввёл пользователь, а не сохранённое
			$form->message = $error;
			$form->messageIsError = true;
			return $form;
		}

		foreach ($submitted as $name => $value) {
			Option::set(ModuleOptions::MODULE_ID, $name, $value);
		}
		$form = new self($submitted);
		$form->justSaved = $request->getPost('save') !== null;   // после «Сохранить» страница делает редирект
		if (!$form->justSaved) {
			$form->message = (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_SAVED');
		}
		return $form;
	}

	/** Была ли ошибка валидации в последнем сохранении. */
	public function hasErrors(): bool
	{
		return $this->messageIsError;
	}

	/** Форма только что сохранена кнопкой «Сохранить» — странице пора сделать редирект (POST/Redirect/GET). */
	public function isJustSaved(): bool
	{
		return $this->justSaved;
	}

	/** @param array<int, array{title:string,state:string,message:string}>|null $diagnostics результаты проверки окружения */
	public function render(?array $diagnostics): void
	{
		if ($this->message !== '') {
			echo '<div class="' . ($this->messageIsError ? 'abcwii-error' : 'abcwii-ok') . '">' . self::escape($this->message) . '</div>';
		}

		$action = Context::getCurrent()->getRequest()->getRequestedPage()
			. '?mid=' . urlencode(ModuleOptions::MODULE_ID) . '&lang=' . LANGUAGE_ID;
		?>

		<form method="post" action="<?= self::escape($action) ?>" class="abcwii-settings">
			<?= bitrix_sessid_post() ?>

			<fieldset>
				<legend><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_SECTION_IMPORT')) ?></legend>
				<?php
				$this->row('default_min_width', $this->numberField('default_min_width', 8));
				$this->row('default_to_preview', $this->flagField('default_to_preview'));
				$this->row('default_to_detail', $this->flagField('default_to_detail'));
				$this->row('default_to_property', $this->flagField('default_to_property'));
				$this->row('default_property_code', $this->textField('default_property_code', 20));
				$this->row('default_dry_run', $this->flagField('default_dry_run'));
				$this->row('jpeg_quality', $this->numberField('jpeg_quality', 5));
				$this->row('max_file_size_mb', $this->numberField('max_file_size_mb', 5));
				$this->row('download_timeout', $this->numberField('download_timeout', 5));
				$this->row('batch_size', $this->numberField('batch_size', 5));
				?>
			</fieldset>

			<fieldset>
				<legend><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_SECTION_TRIM')) ?></legend>
				<?php
				$this->row('trim_bg_tol', $this->numberField('trim_bg_tol', 5));
				$this->row('trim_min_margin_pct', $this->numberField('trim_min_margin_pct', 5));
				$this->row('trim_padding_pct', $this->numberField('trim_padding_pct', 5));
				?>
			</fieldset>

			<fieldset>
				<legend><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_SECTION_QUALITY')) ?></legend>
				<?php
				$this->row('quality_min_width', $this->numberField('quality_min_width', 8));
				$this->row('quality_sharpness_ok', $this->numberField('quality_sharpness_ok', 8));
				$this->row('quality_sharpness_fix', $this->numberField('quality_sharpness_fix', 8));
				$this->row('quality_sharpness_reject', $this->numberField('quality_sharpness_reject', 8));
				$this->row('quality_noise_ok', $this->numberField('quality_noise_ok', 6));
				$this->row('quality_noise_fix', $this->numberField('quality_noise_fix', 6));
				$this->row('quality_clipped_ok_pct', $this->numberField('quality_clipped_ok_pct', 6));
				$this->row('quality_clipped_fix_pct', $this->numberField('quality_clipped_fix_pct', 6));
				$this->row('quality_contrast_ok', $this->numberField('quality_contrast_ok', 6));
				$this->row('quality_contrast_fix', $this->numberField('quality_contrast_fix', 6));
				?>
				<h4><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_QUALITY_ENHANCE_TITLE')) ?></h4>
				<?php
				$this->row('quality_genapi_key', $this->textField('quality_genapi_key', 50, 'password'));
				$this->row('quality_genapi_scale', $this->numberField('quality_genapi_scale', 4));
				$this->row('quality_genapi_model', $this->textField('quality_genapi_model', 30));
				$this->row('quality_genapi_face', $this->flagField('quality_genapi_face'));
				$this->row('quality_genapi_timeout', $this->numberField('quality_genapi_timeout', 6));
				?>
			</fieldset>

			<fieldset>
				<legend><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_SECTION_OCR')) ?></legend>
				<?php
				$this->row('ocr_enabled', $this->flagField('ocr_enabled'));
				$this->row('tesseract_path', $this->textField('tesseract_path', 30));
				$this->row('tesseract_langs', $this->textField('tesseract_langs', 20));
				$this->row('ocr_deep', $this->flagField('ocr_deep'));
				$this->row('wm_regex', $this->textareaField('wm_regex'));
				?>
			</fieldset>

			<fieldset>
				<legend><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_SECTION_AI')) ?></legend>
				<?php
				$this->row('ai_enabled', $this->flagField('ai_enabled'));
				$providers = [];
				foreach (AiProviderFactory::getProviderTitles() as $code => $title) {
					$providers[] = ['value' => $code, 'label' => $title];
				}
				$this->row('ai_provider', $this->selectField('ai_provider', $providers));
				$this->row('ai_timeout', $this->numberField('ai_timeout', 5));
				?>
				<h4><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_PROXY_TITLE')) ?></h4>
				<?php
				$this->row('ai_proxy_enabled', $this->flagField('ai_proxy_enabled'));
				$proxyTypes = [];
				foreach (ProxyOptions::TYPES as $value => $label) {
					$proxyTypes[] = ['value' => $value, 'label' => $label];
				}
				$this->row('ai_proxy_type', $this->selectField('ai_proxy_type', $proxyTypes));
				$this->row('ai_proxy_host', $this->textField('ai_proxy_host', 30));
				$this->row('ai_proxy_port', $this->textField('ai_proxy_port', 6));
				$this->row('ai_proxy_user', $this->textField('ai_proxy_user', 20));
				$this->row('ai_proxy_password', $this->textField('ai_proxy_password', 20, 'password'));
				?>
				<h4><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_PROVIDER_GIGACHAT')) ?></h4>
				<?php
				$this->row('gigachat_key', $this->textField('gigachat_key', 50, 'password'));
				$this->row('gigachat_model', $this->textField('gigachat_model', 30));
				$this->row('gigachat_ca_bundle', $this->textField('gigachat_ca_bundle', 60));
				?>
				<h4><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_PROVIDER_OPENAI')) ?></h4>
				<?php
				$this->row('openai_key', $this->textField('openai_key', 50, 'password'));
				$this->row('openai_model', $this->textField('openai_model', 30));
				$this->row('openai_base_url', $this->textField('openai_base_url', 50));
				?>
				<h4><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_PROVIDER_ANTHROPIC')) ?></h4>
				<?php
				$this->row('anthropic_key', $this->textField('anthropic_key', 50, 'password'));
				$this->row('anthropic_model', $this->textField('anthropic_model', 30));
				$this->row('anthropic_base_url', $this->textField('anthropic_base_url', 50));
				?>
			</fieldset>

			<fieldset>
				<legend><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_SECTION_STORAGE')) ?></legend>
				<?php
				$this->row('storage_dir', $this->textField('storage_dir', 50));
				$this->row('cleanup_protect_minutes', $this->numberField('cleanup_protect_minutes', 5));
				?>
			</fieldset>

			<fieldset>
				<legend><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_SECTION_ACCESS')) ?></legend>
				<?php $this->row('access_groups', $this->groupsField()); ?>
			</fieldset>

			<div class="abcwii-actions">
				<input type="submit" class="adm-btn-save" name="save" value="<?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_SAVE')) ?>">
				<input type="submit" class="adm-btn" name="diag" value="<?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_DIAGNOSE')) ?>">
				<label><input type="checkbox" name="diag_ai" value="Y"><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_DIAGNOSE_AI')) ?></label>
			</div>
		</form>

		<?php if ($diagnostics !== null): ?>
			<h3><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_DIAGNOSTICS_TITLE')) ?></h3>
			<table class="abcwii-table">
				<thead>
				<tr>
					<th style="width:30%"><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_DIAGNOSTICS_CHECK')) ?></th>
					<th><?= self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_DIAGNOSTICS_RESULT')) ?></th>
				</tr>
				</thead>
				<tbody>
				<?php foreach ($diagnostics as $check): ?>
					<tr>
						<td><?= self::escape($check['title']) ?></td>
						<td><span class="abcwii-diag-<?= self::escape($check['state']) ?>">•</span> <?= self::escape($check['message']) ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	/** @param array<string, mixed> $request объект запроса D7 */
	private static function collectSubmitted($request): array
	{
		$values = [];
		foreach (self::TEXT_FIELDS as $name) {
			$values[$name] = trim((string)$request->getPost($name));
		}
		foreach (self::INT_FIELDS as $name => [$min, $max]) {
			$values[$name] = (string)max($min, min($max, (int)$request->getPost($name)));
		}
		foreach (self::FLAG_FIELDS as $name) {
			$values[$name] = (string)$request->getPost($name) === 'Y' ? 'Y' : 'N';
		}
		$groups = $request->getPost('access_groups');
		$values['access_groups'] = (string)json_encode(
			is_array($groups) ? array_values(array_map('intval', $groups)) : [],
			JSON_UNESCAPED_UNICODE
		);
		return $values;
	}

	/** @return string|null текст ошибки или null, если всё корректно */
	private static function validate(array $values): ?string
	{
		if (!AiProviderFactory::isKnown($values['ai_provider'])) {
			return (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_PROVIDER');
		}

		// предупреждение preg_match перехватываем, чтобы объяснить, что не так в выражении
		$regexError = null;
		set_error_handler(static function (int $errno, string $errorText) use (&$regexError): bool {
			$regexError = $errorText;
			return true;
		});
		try {
			$regexValid = preg_match($values['wm_regex'], '') !== false;
		} finally {
			restore_error_handler();
		}
		if (!$regexValid) {
			return (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_REGEX') . ($regexError !== null ? ' ' . $regexError : '');
		}

		$dir = str_replace('\\', '/', $values['storage_dir']);
		if ($dir === '' || $dir[0] !== '/' || strpos($dir, '..') !== false || strpos($dir, ':') !== false) {
			return (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_STORAGE');
		}

		if (!preg_match('~^[a-z0-9_+]+$~i', $values['tesseract_langs'])) {
			return (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_LANGS');
		}

		if ($values['ai_proxy_enabled'] === 'Y') {
			if (trim($values['ai_proxy_host']) === '') {
				return (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_PROXY_HOST');
			}
			$port = (int)$values['ai_proxy_port'];
			if ($port < 1 || $port > 65535) {
				return (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_PROXY_PORT');
			}
			if (!isset(ProxyOptions::TYPES[$values['ai_proxy_type']])) {
				return (string)Loc::getMessage('ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_PROXY_TYPE');
			}
		}
		return null;
	}

	// ------------------------------------------------------------ элементы формы

	/** Строка формы: подпись с подсказкой и поле. Название настройки даёт ключ фразы в lang-файле. */
	private function row(string $name, string $field): void
	{
		$key = 'ABCWWW_IMAGEIMPORT_OPT_' . strtoupper($name);
		$label = (string)Loc::getMessage($key);
		$hint = (string)Loc::getMessage($key . '_HINT');
		echo '<div class="abcwii-row"><div class="abcwii-label">' . self::escape($label);
		if ($hint !== '') {
			echo '<div class="abcwii-hint">' . self::escape($hint) . '</div>';
		}
		echo '</div><div class="abcwii-field">' . $field . '</div></div>';
	}

	private function textField(string $name, int $size, string $type = 'text'): string
	{
		$secret = in_array($name, self::SECRET_FIELDS, true);
		// new-password — чтобы браузер не подставлял в поле ключа пароль от входа в админку
		$autocomplete = $secret ? 'new-password' : 'off';
		return '<input type="' . ($secret ? 'password' : $type) . '" name="' . $name . '" value="' . self::escape($this->values[$name] ?? '')
			. '" size="' . $size . '" autocomplete="' . $autocomplete . '">';
	}

	private function numberField(string $name, int $size): string
	{
		[$min, $max] = self::INT_FIELDS[$name];
		return '<input type="number" name="' . $name . '" value="' . self::escape($this->values[$name] ?? '')
			. '" size="' . $size . '" min="' . $min . '" max="' . $max . '">';
	}

	private function textareaField(string $name): string
	{
		return '<textarea name="' . $name . '">' . self::escape($this->values[$name] ?? '') . '</textarea>';
	}

	/** Чекбокс со скрытым «N»: снятая галка тоже отправляет явное значение. */
	private function flagField(string $name): string
	{
		$checked = ($this->values[$name] ?? 'N') === 'Y';
		return '<input type="hidden" name="' . $name . '" value="N">'
			. '<label><input type="checkbox" name="' . $name . '" value="Y"' . ($checked ? ' checked' : '') . '>'
			. self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_OPT_FLAG_YES')) . '</label>';
	}

	/** @param array<int, array{value:string,label:string}> $options */
	private function selectField(string $name, array $options): string
	{
		$current = (string)($this->values[$name] ?? '');
		$html = '<select name="' . $name . '">';
		foreach ($options as $option) {
			$html .= '<option value="' . self::escape($option['value']) . '"' . ($option['value'] === $current ? ' selected' : '') . '>'
				. self::escape($option['label']) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * Группы пользователей, которым доступен импорт. Группы 1 («Администраторы» — доступ и так есть)
	 * и 2 («Все пользователи», в том числе неавторизованные) в список не попадают.
	 */
	private function groupsField(): string
	{
		$selected = array_map('intval', (array)(json_decode((string)($this->values['access_groups'] ?? '[]'), true) ?: []));
		$by = 'SORT';
		$order = 'ASC';
		$groups = \CGroup::GetList($by, $order, []);
		$html = '';
		while ($group = $groups->Fetch()) {
			$groupId = (int)$group['ID'];
			if (in_array($groupId, self::EXCLUDED_GROUPS, true)) {
				continue;
			}
			$html .= '<label style="display:block;margin:2px 0;">'
				. '<input type="checkbox" name="access_groups[]" value="' . $groupId . '"' . (in_array($groupId, $selected, true) ? ' checked' : '') . '> '
				. self::escape($group['NAME'] . ' [' . $groupId . ']') . '</label>';
		}
		return $html !== '' ? $html : '<span class="abcwii-hint">' . self::escape(Loc::getMessage('ABCWWW_IMAGEIMPORT_OPT_NO_GROUPS')) . '</span>';
	}

	/** @param mixed $value */
	private static function escape($value): string
	{
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
