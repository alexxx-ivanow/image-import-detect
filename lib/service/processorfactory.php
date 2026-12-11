<?php
namespace Abcwww\Imageimport\Service;

use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Dto\ImportOptions;
use Abcwww\Imageimport\Repository\ElementRepositoryInterface;
use Abcwww\Imageimport\Service\Ai\AiDetector;
use Abcwww\Imageimport\Service\Ai\AiProviderFactory;
use Abcwww\Imageimport\Service\Ai\Http\CurlClient;
use Abcwww\Imageimport\Service\Image\Downloader;
use Abcwww\Imageimport\Service\Image\FileStorage;
use Abcwww\Imageimport\Service\Image\SecurityChecker;
use Abcwww\Imageimport\Service\Watermark\ChainDetector;
use Abcwww\Imageimport\Service\Watermark\Ocr\TesseractDetector;

/** Собирает RowProcessor: настраивает шаги конвейера по опциям запуска и настройкам модуля. */
final class ProcessorFactory
{
	private ModuleOptions $config;
	private FileStorage $storage;
	private ElementRepositoryInterface $elements;

	public function __construct(ModuleOptions $config, FileStorage $storage, ElementRepositoryInterface $elements)
	{
		$this->config = $config;
		$this->storage = $storage;
		$this->elements = $elements;
	}

	public function create(ImportOptions $options, int $sessionId): RowProcessor
	{
		$settings = $this->config->imageSettings($options);
		return new RowProcessor(
			new Downloader($settings),
			new SecurityChecker($settings),
			new ChainDetector($this->watermarkDetectors($options)),
			$this->elements,
			$this->storage,
			$options,
			$settings,
			$sessionId
		);
	}

	/** Детекторы в порядке удорожания: сначала бесплатный OCR, затем платный AI. */
	private function watermarkDetectors(ImportOptions $options): array
	{
		$detectors = [];

		if ($this->config->ocrEnabled() && TesseractDetector::isAvailable($this->config->tesseractPath())) {
			$detectors[] = new TesseractDetector(
				$this->config->tesseractPath(),
				$this->config->tesseractLangs(),
				$this->config->ocrDeep(),
				$this->config->wmRegex()
			);
		}

		if ($options->aiCheck && $this->config->aiEnabled()) {
			$code = $this->config->aiProviderCode();
			$providerConfig = $this->config->aiProviderConfig($code);
			$providerConfig->sslInsecure = $options->sslInsecure;
			if ($providerConfig->isConfigured()) {
				$detectors[] = new AiDetector(AiProviderFactory::create($code, $providerConfig, new CurlClient()));
			}
		}

		return $detectors;
	}

	/** Доступна ли AI-проверка при таких опциях запуска (для предупреждений окружения). */
	public function isAiAvailable(ImportOptions $options): bool
	{
		if (!$options->aiCheck || !$this->config->aiEnabled()) {
			return false;
		}
		return $this->config->aiProviderConfig($this->config->aiProviderCode())->isConfigured();
	}
}
