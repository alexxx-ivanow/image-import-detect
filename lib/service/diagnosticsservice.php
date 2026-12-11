<?php
namespace Abcwww\Imageimport\Service;

use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Service\Ai\AiProviderFactory;
use Abcwww\Imageimport\Service\Ai\Http\CurlClient;
use Abcwww\Imageimport\Service\Ai\Http\ProxyOptions;
use Abcwww\Imageimport\Service\Image\FileStorage;
use Abcwww\Imageimport\Service\Image\TempFile;
use Abcwww\Imageimport\Service\Watermark\Ocr\TesseractDetector;

/** Проверка окружения для страницы настроек: расширения, каталог, OCR, AI, доступ. */
final class DiagnosticsService
{
	public const STATE_OK = 'ok';
	public const STATE_WARNING = 'warning';
	public const STATE_ERROR = 'error';

	private ModuleOptions $config;
	private string $documentRoot;

	public function __construct(ModuleOptions $config, string $documentRoot)
	{
		$this->config = $config;
		$this->documentRoot = $documentRoot;
	}

	/**
	 * @param bool $withAiRequest выполнить ли пробный запрос к AI-провайдеру (тратит запросы API)
	 * @return array<int, array{title:string,state:string,message:string}>
	 */
	public function run(bool $withAiRequest = false): array
	{
		return [
			$this->checkExtensions(),
			$this->checkStorage(),
			$this->checkRegex(),
			$this->checkTesseract(),
			$this->checkAi($withAiRequest),
			$this->checkAccess(),
		];
	}

	/**
	 * Сертификаты из PEM-файла (в bundle может быть несколько).
	 * @return array<int, array{name:string,validTo:?int,expired:bool}>
	 */
	public static function readCertificates(string $bundle): array
	{
		if (!function_exists('openssl_x509_parse')) {
			return [];
		}
		$content = (string)@file_get_contents($bundle);
		if ($content === '') {
			return [];
		}
		preg_match_all('~-----BEGIN CERTIFICATE-----(.*?)-----END CERTIFICATE-----~s', $content, $matches);
		$certificates = [];
		foreach ($matches[1] as $body) {
			$parsed = openssl_x509_parse('-----BEGIN CERTIFICATE-----' . $body . '-----END CERTIFICATE-----');
			if (!is_array($parsed)) {
				continue;
			}
			$validTo = isset($parsed['validTo_time_t']) ? (int)$parsed['validTo_time_t'] : null;
			$certificates[] = [
				'name' => (string)($parsed['subject']['CN'] ?? 'сертификат'),
				'validTo' => $validTo,
				'expired' => $validTo !== null && $validTo < time(),
			];
		}
		return $certificates;
	}

	/** @return array{title:string,state:string,message:string} */
	private function checkExtensions(): array
	{
		$missing = [];
		foreach (EnvironmentChecker::REQUIRED_EXTENSIONS as $extension) {
			if (!extension_loaded($extension)) {
				$missing[] = $extension;
			}
		}
		if ($missing !== []) {
			return $this->check('Расширения PHP', self::STATE_ERROR, 'Не хватает: ' . implode(', ', $missing));
		}
		return $this->check('Расширения PHP', self::STATE_OK, 'Все нужные расширения загружены');
	}

	/** @return array{title:string,state:string,message:string} */
	private function checkStorage(): array
	{
		$storage = new FileStorage($this->documentRoot, $this->config->storageDir());
		$status = $storage->status();
		$title = 'Каталог хранения';

		if ($status['exists'] && $status['writable']) {
			return $this->check($title, self::STATE_OK, $status['root'] . ' — доступен для записи');
		}
		if (!$status['exists'] && $status['canCreate']) {
			return $this->check($title, self::STATE_OK, $status['root'] . ' — будет создан при первом запуске');
		}
		$owner = $status['exists'] ? $status['root'] : dirname($status['root']);
		return $this->check(
			$title,
			self::STATE_ERROR,
			'PHP не может писать в ' . $status['root'] . ' (PHP работает от «' . $status['phpUser'] . '», каталог принадлежит «' . $status['owner'] . '»). '
			. 'Выполните на сервере: mkdir -p ' . $status['root'] . ' && chown -R ' . $status['phpUser'] . ' ' . $owner
		);
	}

	/** @return array{title:string,state:string,message:string} */
	private function checkRegex(): array
	{
		// предупреждение preg_match перехватываем, чтобы показать, что именно не так в выражении
		$error = null;
		set_error_handler(static function (int $errno, string $errorText) use (&$error): bool {
			$error = $errorText;
			return true;
		});
		try {
			$valid = preg_match($this->config->wmRegex(), '') !== false;
		} finally {
			restore_error_handler();
		}

		if ($valid) {
			return $this->check('Регулярка водяных знаков', self::STATE_OK, 'Выражение компилируется');
		}
		return $this->check(
			'Регулярка водяных знаков',
			self::STATE_ERROR,
			'Регулярное выражение содержит ошибку — OCR ничего не найдёт' . ($error !== null ? ': ' . $error : '')
		);
	}

	/** @return array{title:string,state:string,message:string} */
	private function checkTesseract(): array
	{
		$title = 'Tesseract (OCR)';
		if (!$this->config->ocrEnabled()) {
			return $this->check($title, self::STATE_WARNING, 'OCR отключён в настройках модуля');
		}

		$binary = $this->config->tesseractPath();
		if (!TesseractDetector::isAvailable($binary)) {
			return $this->check(
				$title,
				self::STATE_ERROR,
				'Бинарник «' . $binary . '» не найден. Установите: apt install tesseract-ocr tesseract-ocr-tur tesseract-ocr-rus'
			);
		}

		$required = array_values(array_filter(explode('+', $this->config->tesseractLangs()), static fn($lang) => trim($lang) !== ''));
		$installed = TesseractDetector::installedLanguages($binary);
		$missing = array_diff($required, $installed);
		if ($missing !== []) {
			$packages = implode(' ', array_map(static fn($lang) => 'tesseract-ocr-' . $lang, $missing));
			return $this->check(
				$title,
				self::STATE_ERROR,
				TesseractDetector::version($binary) . ' — нет языков распознавания: ' . implode(', ', $missing) . '. Установите: apt install ' . $packages
			);
		}
		return $this->check($title, self::STATE_OK, TesseractDetector::version($binary) . ', языки: ' . implode(', ', $required));
	}

	/** @return array{title:string,state:string,message:string} */
	private function checkAi(bool $withAiRequest): array
	{
		if (!$this->config->aiEnabled()) {
			return $this->check('AI-проверка', self::STATE_WARNING, 'AI отключён в настройках модуля');
		}

		$code = $this->config->aiProviderCode();
		$title = AiProviderFactory::getProviderTitles()[$code] ?? $code;
		$config = $this->config->aiProviderConfig($code);

		$problems = [];
		if ($config->apiKey === '') {
			$problems[] = 'не задан ключ API';
		}
		if ($config->model === '') {
			$problems[] = 'не задана модель';
		}

		if ($code === AiProviderFactory::GIGACHAT) {
			$bundle = $config->caBundlePath;
			$certificates = $bundle === null ? [] : self::readCertificates($bundle);
			if ($certificates === []) {
				$problems[] = 'файл сертификата НУЦ недоступен для PHP: ' . ($bundle ?? 'не задан') . ' (проверьте путь и open_basedir)';
			} else {
				foreach ($certificates as $certificate) {
					if ($certificate['expired']) {
						$problems[] = 'сертификат «' . $certificate['name'] . '" истёк ' . date('d.m.Y', (int)$certificate['validTo']);
					}
				}
			}
		}
		if ($problems !== []) {
			return $this->check('AI-проверка: ' . $title, self::STATE_ERROR, implode('; ', $problems));
		}

		$details = 'провайдер ' . $title . ', модель ' . $config->model;
		if ($config->proxy instanceof ProxyOptions) {
			$details .= '; через прокси ' . $config->proxy->type() . ' ' . $config->proxy->address();
		}
		if ($code === AiProviderFactory::GIGACHAT) {
			foreach (self::readCertificates((string)$config->caBundlePath) as $certificate) {
				$details .= '; сертификат «' . $certificate['name'] . '" действует до ' . date('d.m.Y', (int)$certificate['validTo']);
			}
		}
		if (!$withAiRequest) {
			return $this->check('AI-проверка: ' . $title, self::STATE_OK, 'Настроен (' . $details . '). Пробный запрос не выполнялся.');
		}

		// пробный запрос: чистая картинка без знаков — ожидаем ответ «водяного знака нет»
		$testImage = null;
		try {
			$testImage = self::testImage();
			$verdict = AiProviderFactory::create($code, $config, new CurlClient())->checkWatermark($testImage);
			$answer = $verdict->found ? 'модель нашла знак на чистой картинке' : 'модель подтвердила отсутствие знака';
			return $this->check('AI-проверка: ' . $title, self::STATE_OK, 'Пробный запрос выполнен (' . $details . '): ' . $answer);
		} catch (\Throwable $e) {
			return $this->check('AI-проверка: ' . $title, self::STATE_ERROR, 'Пробный запрос не удался: ' . $e->getMessage());
		} finally {
			if ($testImage !== null) {
				@unlink($testImage);
			}
		}
	}

	/** Белый фон с серым прямоугольником: картинка, на которой точно нет водяных знаков. */
	private static function testImage(): string
	{
		$image = imagecreatetruecolor(900, 600);
		imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
		imagefilledrectangle($image, 250, 150, 650, 450, imagecolorallocate($image, 120, 120, 120));
		$path = TempFile::create('abcwii_test_', 'jpg');
		imagejpeg($image, $path, 90);
		imagedestroy($image);
		return $path;
	}

	/** @return array{title:string,state:string,message:string} */
	private function checkAccess(): array
	{
		$groups = $this->config->accessGroups();
		if ($groups === []) {
			return $this->check('Доступ', self::STATE_OK, 'Только администраторы и группы с правом на модуль не ниже R в настройках групп пользователей');
		}
		return $this->check(
			'Доступ',
			self::STATE_OK,
			'Администраторы, группы с правом на модуль не ниже R и группы из этой настройки: ID ' . implode(', ', $groups)
		);
	}

	/** @return array{title:string,state:string,message:string} */
	private function check(string $title, string $state, string $message): array
	{
		return ['title' => $title, 'state' => $state, 'message' => $message];
	}
}
