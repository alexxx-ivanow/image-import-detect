<?php
/**
 * Значения настроек по умолчанию.
 * Битрикс использует этот файл для кнопки «по умолчанию» на странице настроек;
 * тот же список продублирован в Abcwww\Imageimport\Config\ModuleOptions::defaults().
 */

$abcwww_imageimport_default_option = [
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
	'wm_regex' => '~(https?://|www\.|\b[a-z0-9-]{3,}\.(com|net|org|ru|tr|com\.tr|by|ua|kz|pl|de)\b|©|\(c\)|shutterstock|depositphotos|istock|alamy|getty|adobe\s*stock|watermark|sample|preview)~iu',

	'ai_enabled' => 'Y',
	'ai_provider' => 'gigachat',
	'ai_timeout' => '60',

	'ai_proxy_enabled' => 'N',
	'ai_proxy_type' => 'http',
	'ai_proxy_host' => '',
	'ai_proxy_port' => '',
	'ai_proxy_user' => '',
	'ai_proxy_password' => '',

	'gigachat_key' => '',
	'gigachat_model' => 'GigaChat-2-Max',
	'gigachat_scope' => 'GIGACHAT_API_PERS',
	'gigachat_auth_url' => 'https://ngw.devices.sberbank.ru:9443/api/v2/oauth',
	'gigachat_base_url' => 'https://gigachat.devices.sberbank.ru/api/v1',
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
