<?php
namespace Abcwww\Imageimport\Service;

use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Dto\ImportOptions;
use Abcwww\Imageimport\Service\Ai\AiProviderFactory;
use Abcwww\Imageimport\Service\Watermark\Ocr\TesseractDetector;

/** Предупреждения окружения на момент запуска: что не работает и что поэтому будет пропущено. */
final class EnvironmentChecker
{
	public const REQUIRED_EXTENSIONS = ['gd', 'curl', 'fileinfo', 'openssl', 'zip', 'mbstring', 'simplexml'];

	private ModuleOptions $config;
	private ProcessorFactory $processors;

	public function __construct(ModuleOptions $config, ProcessorFactory $processors)
	{
		$this->config = $config;
		$this->processors = $processors;
	}

	/** @return string[] */
	public function check(ImportOptions $options): array
	{
		$notices = [];

		$missing = [];
		foreach (self::REQUIRED_EXTENSIONS as $extension) {
			if (!extension_loaded($extension)) {
				$missing[] = $extension;
			}
		}
		if ($missing !== []) {
			$notices[] = 'Нужны расширения PHP: ' . implode(', ', $missing);
		}

		$ocr = $this->config->ocrEnabled() && TesseractDetector::isAvailable($this->config->tesseractPath());
		if ($this->config->ocrEnabled() && !$ocr) {
			$notices[] = 'tesseract не найден — OCR-проверка watermark отключена';
		}

		$ai = $this->processors->isAiAvailable($options);
		if ($options->aiCheck && !$ai) {
			$title = AiProviderFactory::getProviderTitles()[$this->config->aiProviderCode()] ?? 'AI';
			$notices[] = 'AI-проверка включена, но провайдер ' . $title . ' не настроен '
				. '(нет ключа или модели в настройках модуля либо AI там отключён) — проверка будет пропускаться';
		}

		if (!$ocr && !$ai) {
			$notices[] = 'Проверка watermark сейчас НЕ выполняется (нет ни tesseract, ни AI-проверки)';
		}
		if ($ocr && !$ai) {
			$notices[] = 'Работает только OCR: полупрозрачные и диагональные знаки (например, Shutterstock) tesseract часто не видит — для надёжности включите AI-проверку';
		}
		if (!$options->hasDestination()) {
			$notices[] = 'Не выбрано ни одного места записи: свойство, PREVIEW_PICTURE, DETAIL_PICTURE';
		}
		if (!$options->toProperty && $options->skipPropertyFilled) {
			$notices[] = '«Пропускать заполненные» относится к свойству, но свойство не выбрано — настройка не действует';
		}
		if ($options->sslInsecure) {
			$notices[] = 'ВНИМАНИЕ: проверка SSL для AI-провайдера отключена (запросы уязвимы к подмене сервера). '
				. 'После обновления сертификата выключите эту галку!';
		}

		return $notices;
	}
}
