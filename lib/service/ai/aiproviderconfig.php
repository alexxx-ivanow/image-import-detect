<?php
namespace Abcwww\Imageimport\Service\Ai;

use Abcwww\Imageimport\Service\Ai\Http\ProxyOptions;

/** Настройки одного AI-провайдера. Собираются из опций модуля (ModuleOptions::aiProviderConfig). */
final class AiProviderConfig
{
	public string $apiKey = '';
	public string $model = '';
	/** Адрес API. Пусто — адрес провайдера по умолчанию. */
	public string $baseUrl = '';
	public int $timeout = 60;

	/** Файл сертификата для проверки SSL (для GigaChat — сертификат НУЦ Минцифры). */
	public ?string $caBundlePath = null;
	/** Аварийное отключение проверки SSL. Включается галкой на странице импорта на один запуск. */
	public bool $sslInsecure = false;

	/** Прокси для запросов к API (общий для всех провайдеров). null — напрямую. */
	public ?ProxyOptions $proxy = null;

	/** Провайдерские параметры: у GigaChat — scope и адрес OAuth. @var array<string, mixed> */
	public array $extra = [];

	public function isConfigured(): bool
	{
		return $this->apiKey !== '' && $this->model !== '';
	}
}
