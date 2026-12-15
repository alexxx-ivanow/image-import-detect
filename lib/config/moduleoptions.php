<?php
namespace Abcwww\Imageimport\Config;

use Abcwww\Imageimport\Dto\ImageSettings;
use Abcwww\Imageimport\Dto\ImportOptions;
use Abcwww\Imageimport\Quality\EnhanceParams;
use Abcwww\Imageimport\Quality\QualityThresholds;
use Abcwww\Imageimport\Service\Ai\AiProviderConfig;
use Abcwww\Imageimport\Service\Ai\AiProviderFactory;
use Abcwww\Imageimport\Service\Ai\Http\ProxyOptions;
use Bitrix\Main\Config\Option;

/**
 * Настройки модуля: значения по умолчанию, чтение из опций и преобразование в объекты,
 * с которыми работают сервисы. Сами сервисы про Битрикс-опции не знают.
 */
final class ModuleOptions
{
	public const MODULE_ID = 'abcwww.imageimport';

	public const DEFAULT_WM_REGEX = '~(https?://|www\.|\b[a-z0-9-]{3,}\.(com|net|org|ru|tr|com\.tr|by|ua|kz|pl|de)\b|©|\(c\)|shutterstock|depositphotos|istock|alamy|getty|adobe\s*stock|watermark|sample|preview)~iu';

	/** @var array<string, string> */
	private array $values;

	/** @param array<string, mixed> $values переопределения поверх значений по умолчанию */
	public function __construct(array $values = [])
	{
		$this->values = array_merge(self::defaults(), array_filter($values, static fn($v) => $v !== null));
	}

	/** Значения по умолчанию. Должны совпадать с default_option.php. */
	public static function defaults(): array
	{
		return [
			'default_min_width' => '800',
			'default_to_preview' => 'Y',
			'default_to_detail' => 'Y',
			'default_to_property' => 'N',
			'default_property_code' => 'MORE_PHOTO',
			'default_dry_run' => 'Y',

			'jpeg_quality' => '92',
			'max_file_size_mb' => '15',
			'download_timeout' => '30',
			'batch_size' => '5',

			'trim_bg_tol' => '22',
			'trim_min_margin_pct' => '6',
			'trim_padding_pct' => '4',

			'quality_sharpness_ok' => '120',
			'quality_sharpness_fix' => '40',
			'quality_sharpness_reject' => '12',
			'quality_noise_ok' => '4',
			'quality_noise_fix' => '10',
			'quality_clipped_ok_pct' => '5',
			'quality_clipped_fix_pct' => '12',
			'quality_contrast_ok' => '30',
			'quality_contrast_fix' => '15',
			'quality_min_width' => '800',

			'quality_genapi_key' => '',
			'quality_genapi_scale' => '2',
			'quality_genapi_model' => 'RealESRGAN_x4plus',
			'quality_genapi_face' => 'N',
			'quality_genapi_timeout' => '120',

			'ocr_enabled' => 'Y',
			'tesseract_path' => 'tesseract',
			'tesseract_langs' => 'eng+tur+rus',
			'ocr_deep' => 'N',
			'wm_regex' => self::DEFAULT_WM_REGEX,

			'ai_enabled' => 'Y',
			'ai_provider' => AiProviderFactory::GIGACHAT,
			'ai_timeout' => '60',

			'ai_proxy_enabled' => 'N',
			'ai_proxy_type' => ProxyOptions::TYPE_HTTP,
			'ai_proxy_host' => '',
			'ai_proxy_port' => '',
			'ai_proxy_user' => '',
			'ai_proxy_password' => '',

			'gigachat_key' => '',
			'gigachat_model' => 'GigaChat-2-Max',
			'gigachat_scope' => 'GIGACHAT_API_PERS',
			'gigachat_auth_url' => 'https://ngw.devices.sberbank.ru:9443/api/v2/oauth',
			'gigachat_base_url' => 'https://gigachat.devices.sberbank.ru/api/v1',
			// Пусто — сертификат НУЦ из поставки модуля (cert/gigachat_ca_bundle.pem).
			'gigachat_ca_bundle' => '',

			'openai_key' => '',
			'openai_model' => 'gpt-4o-mini',
			'openai_base_url' => 'https://api.openai.com/v1',

			'anthropic_key' => '',
			'anthropic_model' => 'claude-3-5-haiku-latest',
			'anthropic_base_url' => 'https://api.anthropic.com/v1',

			'storage_dir' => '/upload/abcwww.imageimport/',
			'cleanup_protect_minutes' => '30',

			'access_groups' => '[]',
		];
	}

	public static function load(): self
	{
		$values = [];
		foreach (array_keys(self::defaults()) as $name) {
			$values[$name] = Option::get(self::MODULE_ID, $name, null);
		}
		return new self($values);
	}

	/** «Да»/«нет» в опциях хранятся как Y/N. */
	public static function yesNo(bool $value): string
	{
		return $value ? 'Y' : 'N';
	}

	/** Все настройки в исходном строковом виде (для формы настроек). @return array<string, string> */
	public function values(): array
	{
		return $this->values;
	}

	// ---------------------------------------------------------------- чтение

	public function str(string $name): string
	{
		return trim((string)($this->values[$name] ?? ''));
	}

	private function int(string $name, int $min, int $max): int
	{
		return min($max, max($min, (int)$this->str($name)));
	}

	private function bool(string $name): bool
	{
		return $this->str($name) === 'Y';
	}

	// ---------------------------------------------------------------- импорт

	/** Опции, подставляемые в форму нового импорта. */
	public function defaultImportOptions(): ImportOptions
	{
		$o = new ImportOptions();
		$o->dryRun = $this->bool('default_dry_run');
		$o->toPreview = $this->bool('default_to_preview');
		$o->toDetail = $this->bool('default_to_detail');
		$o->toProperty = $this->bool('default_to_property');
		$o->propertyCode = $this->str('default_property_code') ?: 'MORE_PHOTO';
		$o->minWidth = $this->int('default_min_width', 1, 100000);
		return $o;
	}

	public function imageSettings(ImportOptions $options): ImageSettings
	{
		$s = new ImageSettings();
		$s->minWidth = $options->minWidth;
		$s->jpegQuality = $this->int('jpeg_quality', 40, 100);
		$s->trimBgTol = $this->int('trim_bg_tol', 0, 255);
		$s->trimMinMargin = $this->int('trim_min_margin_pct', 0, 50) / 100;
		$s->trimPadding = $this->int('trim_padding_pct', 0, 50) / 100;
		$s->maxBytes = $this->int('max_file_size_mb', 1, 512) * 1048576;
		$s->downloadTimeout = $this->int('download_timeout', 5, 600);
		return $s;
	}

	/** Строк за один AJAX-шаг. */
	public function batchSize(): int
	{
		return $this->int('batch_size', 1, 50);
	}

	// ---------------------------------------------------------------- качество

	/** Пороги зон качества из настроек. */
	public function qualityThresholds(): QualityThresholds
	{
		$t = new QualityThresholds();
		$t->sharpnessOk = max(1.0, (float)$this->str('quality_sharpness_ok'));
		$t->sharpnessFix = max(1.0, (float)$this->str('quality_sharpness_fix'));
		$t->sharpnessReject = max(1.0, (float)$this->str('quality_sharpness_reject'));
		$t->noiseOk = max(0.0, (float)$this->str('quality_noise_ok'));
		$t->noiseFix = max(0.0, (float)$this->str('quality_noise_fix'));
		// в настройках — проценты, детектор работает с долей
		$t->clippedOk = max(0.0, min(100.0, (float)$this->str('quality_clipped_ok_pct'))) / 100;
		$t->clippedFix = max(0.0, min(100.0, (float)$this->str('quality_clipped_fix_pct'))) / 100;
		$t->contrastOk = max(0.0, (float)$this->str('quality_contrast_ok'));
		$t->contrastFix = max(0.0, (float)$this->str('quality_contrast_fix'));
		$t->minWidth = $this->int('quality_min_width', 1, 100000);
		// защита от перепутанных границ: ok-порог всегда не ниже fix, fix не ниже reject
		$t->sharpnessFix = min($t->sharpnessFix, $t->sharpnessOk);
		$t->sharpnessReject = min($t->sharpnessReject, $t->sharpnessFix);
		$t->noiseFix = max($t->noiseFix, $t->noiseOk);
		$t->clippedFix = max($t->clippedFix, $t->clippedOk);
		$t->contrastFix = min($t->contrastFix, $t->contrastOk);
		return $t;
	}

	/** Параметры улучшения у провайдера (GenAPI). */
	public function qualityEnhanceParams(): EnhanceParams
	{
		$p = new EnhanceParams();
		$scale = (int)$this->str('quality_genapi_scale');
		$p->scale = in_array($scale, [2, 4], true) ? $scale : 2;
		$p->model = $this->str('quality_genapi_model') ?: 'RealESRGAN_x4plus';
		$p->face = $this->bool('quality_genapi_face');
		return $p;
	}

	public function qualityGenApiKey(): string
	{
		return $this->str('quality_genapi_key');
	}

	/** Таймаут запроса к GenAPI, секунд (60–120). */
	public function qualityGenApiTimeout(): int
	{
		return $this->int('quality_genapi_timeout', 60, 120);
	}

	public function storageDir(): string	{
		$dir = str_replace('\\', '/', $this->str('storage_dir'));
		if ($dir === '' || strpos($dir, '..') !== false) {
			$dir = '/upload/abcwww.imageimport/';
		}
		return '/' . trim($dir, '/');
	}

	public function cleanupProtectMinutes(): int
	{
		return $this->int('cleanup_protect_minutes', 0, 1440);
	}

	/** @return int[] ID групп пользователей, которым доступен импорт */
	public function accessGroups(): array
	{
		$decoded = json_decode($this->str('access_groups'), true);
		return is_array($decoded) ? array_values(array_map('intval', $decoded)) : [];
	}

	// ---------------------------------------------------------------- OCR

	public function ocrEnabled(): bool
	{
		return $this->bool('ocr_enabled');
	}

	public function ocrDeep(): bool
	{
		return $this->bool('ocr_deep');
	}

	public function tesseractPath(): string
	{
		return $this->str('tesseract_path') ?: 'tesseract';
	}

	public function tesseractLangs(): string
	{
		$langs = $this->str('tesseract_langs');
		if (!preg_match('~^[a-z0-9_+]+$~i', $langs)) {
			$langs = 'eng+tur+rus';
		}
		return $langs;
	}

	public function wmRegex(): string
	{
		return $this->str('wm_regex');
	}

	/** Регулярка водяных знаков компилируется без ошибки. */
	public function isWmRegexValid(): bool
	{
		return @preg_match($this->wmRegex(), '') !== false;
	}

	// ---------------------------------------------------------------- AI

	public function aiEnabled(): bool
	{
		return $this->bool('ai_enabled');
	}

	public function aiProviderCode(): string
	{
		$code = strtolower($this->str('ai_provider'));
		return AiProviderFactory::isKnown($code) ? $code : AiProviderFactory::GIGACHAT;
	}

	/** @param string $code код провайдера, см. AiProviderFactory */
	public function aiProviderConfig(string $code): AiProviderConfig
	{
		$c = new AiProviderConfig();
		$c->timeout = $this->int('ai_timeout', 5, 600);
		$c->proxy = $this->aiProxy();

		switch ($code) {
			case AiProviderFactory::OPENAI:
				$c->apiKey = $this->str('openai_key');
				$c->model = $this->str('openai_model');
				$c->baseUrl = $this->str('openai_base_url');
				break;

			case AiProviderFactory::ANTHROPIC:
				$c->apiKey = $this->str('anthropic_key');
				$c->model = $this->str('anthropic_model');
				$c->baseUrl = $this->str('anthropic_base_url');
				break;

			default:
				$c->apiKey = $this->str('gigachat_key');
				$c->model = $this->str('gigachat_model');
				$c->baseUrl = $this->str('gigachat_base_url');
				$c->caBundlePath = $this->gigachatCaBundle();
				$c->extra = [
					'scope' => $this->str('gigachat_scope') ?: 'GIGACHAT_API_PERS',
					'auth_url' => $this->str('gigachat_auth_url'),
				];
		}
		return $c;
	}

	/**
	 * Прокси для запросов к AI-провайдеру (общий для всех провайдеров).
	 * Выключен или недозаполнен (нет хоста/порта) — null, запросы идут напрямую.
	 */
	public function aiProxy(): ?ProxyOptions
	{
		if (!$this->bool('ai_proxy_enabled')) {
			return null;
		}
		return ProxyOptions::fromSettings(
			$this->str('ai_proxy_type'),
			$this->str('ai_proxy_host'),
			$this->str('ai_proxy_port'),
			$this->str('ai_proxy_user'),
			$this->str('ai_proxy_password')
		);
	}

	/** Путь к сертификату НУЦ: из настройки или из поставки модуля. */
	public function gigachatCaBundle(): ?string	{
		$path = $this->str('gigachat_ca_bundle');
		if ($path === '') {
			$path = self::bundledCaBundle();
		}
		return $path === '' ? null : $path;
	}

	public static function bundledCaBundle(): string
	{
		$path = dirname(__DIR__, 2) . '/cert/gigachat_ca_bundle.pem';
		return str_replace('\\', '/', $path);
	}
}
