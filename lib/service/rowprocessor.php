<?php
namespace Abcwww\Imageimport\Service;

use Abcwww\Imageimport\Dto\ImageSettings;
use Abcwww\Imageimport\Dto\ImportOptions;
use Abcwww\Imageimport\Dto\RowData;
use Abcwww\Imageimport\Dto\RowResult;
use Abcwww\Imageimport\Repository\ElementRepositoryInterface;
use Abcwww\Imageimport\Service\Image\Downloader;
use Abcwww\Imageimport\Service\Image\FileStorage;
use Abcwww\Imageimport\Service\Image\ImageProcessor;
use Abcwww\Imageimport\Service\Image\SecurityChecker;
use Abcwww\Imageimport\Service\Watermark\WatermarkDetectorInterface;

/**
 * Конвейер обработки одной строки: товар и правила пропуска -> скачивание -> безопасность ->
 * минимальная ширина -> водяные знаки -> обрезка полей -> перекодирование -> запись в Битрикс.
 */
final class RowProcessor
{
	private Downloader $downloader;
	private SecurityChecker $security;
	private WatermarkDetectorInterface $watermarks;
	private ElementRepositoryInterface $elements;
	private FileStorage $storage;
	private ImportOptions $options;
	private ImageSettings $settings;
	private int $sessionId;

	public function __construct(
		Downloader $downloader,
		SecurityChecker $security,
		WatermarkDetectorInterface $watermarks,
		ElementRepositoryInterface $elements,
		FileStorage $storage,
		ImportOptions $options,
		ImageSettings $settings,
		int $sessionId
	) {
		$this->downloader = $downloader;
		$this->security = $security;
		$this->watermarks = $watermarks;
		$this->elements = $elements;
		$this->storage = $storage;
		$this->options = $options;
		$this->settings = $settings;
		$this->sessionId = $sessionId;
	}

	/**
	 * Обрабатывает строку. Возвращает итоговый статус; исключение означает сбой самого шага
	 * (нет связи с сайтом-источником, ошибка API и т.п.) — вызывающий код записывает его как ERROR.
	 */
	public function process(RowData $row): RowResult
	{
		if (!$row->valid) {
			return RowResult::error('Некорректная строка');
		}

		$elementId = $row->elementId;
		$propertyCode = $this->options->propertyCode;

		// 0. Товар и правила пропуска
		$iblockId = $this->elements->getIblockId($elementId);
		if ($iblockId === 0) {
			return RowResult::error("Элемент $elementId не найден");
		}
		if ($this->options->toProperty) {
			if (!$this->elements->propertyExists($iblockId, $propertyCode)) {
				return RowResult::error("Свойство $propertyCode не найдено в инфоблоке $iblockId");
			}
			if ($this->options->skipPropertyFilled && $this->elements->isPropertyFilled($elementId, $iblockId, $propertyCode)) {
				return RowResult::skip("свойство $propertyCode уже заполнено");
			}
		}
		if (
			$this->options->wantsMainPictures()
			&& $this->options->skipMainFilled
			&& $this->elements->hasMainPicturesFilled($elementId, $this->options->toPreview, $this->options->toDetail)
		) {
			return RowResult::skip('PREVIEW/DETAIL уже заполнено');
		}

		// 1. Скачивание + проверка безопасности
		$binary = $this->downloader->download($row->url);
		$securityReason = $this->security->check($binary);
		if ($securityReason !== null) {
			return RowResult::rejected('Безопасность: ' . $securityReason);
		}

		// 2. Декодирование и минимальная ширина (по оригиналу)
		$image = ImageProcessor::decode($binary);
		if ($image === null) {
			return RowResult::rejected('Не удалось декодировать изображение');
		}

		try {
			$width = imagesx($image);
			if ($width < $this->settings->minWidth) {
				return RowResult::rejected("Ширина $width меньше минимума {$this->settings->minWidth}px");
			}

			// 3. Водяные знаки — по оригинальному файлу: перекодирование меняет результат tesseract
			$temp = ImageProcessor::toTempOriginal($binary);
			try {
				$verdict = $this->watermarks->detect($temp);
			} finally {
				@unlink($temp);
			}
			if ($verdict !== null) {
				return RowResult::rejected('Watermark (' . $verdict->source . '): ' . $verdict->reason);
			}

			// 4. Обрезка лишних полей
			[$image, $trimmed] = ImageProcessor::trimMargins($image, $this->settings);
			if ($image === null) {
				return RowResult::rejected('Пустое изображение (нет предмета на фоне)');
			}
			$width = imagesx($image);
			$height = imagesy($image);
			if ($trimmed && $width < $this->settings->minWidth) {
				// после обрезки ширина стала меньше минимума — дополняем белым холстом до квадрата
				$image = ImageProcessor::padToSquare($image, max($width, $height, $this->settings->minWidth));
				$width = imagesx($image);
				$height = imagesy($image);
				$trimmed = "обрезано и дополнено белым до {$width}x{$height}";
			}
			$note = is_string($trimmed) ? $trimmed : ($trimmed ? "обрезано до {$width}x{$height}" : "{$width}x{$height}");

			// 5. «Чистая» перекодированная копия: метаданные и возможный payload уничтожены
			$fileName = sprintf('%d_%s.jpg', $elementId, substr(md5($row->url), 0, 8));
			$absolute = $this->storage->sessionDir($this->sessionId) . '/' . $fileName;
			ImageProcessor::saveJpeg($image, $absolute, $this->settings->jpegQuality);
		} finally {
			if ($image instanceof \GdImage) {
				imagedestroy($image);
			}
		}
		$relative = $this->storage->relative($absolute);

		if ($this->options->dryRun) {
			return RowResult::ok("dry-run, $note", $relative);
		}

		// 6. Запись в Битрикс
		$targets = [];
		if ($this->options->toProperty) {
			$this->elements->appendToProperty($elementId, $iblockId, $propertyCode, $absolute);
			$targets[] = "свойство $propertyCode";
		}
		if ($this->options->wantsMainPictures()) {
			$written = $this->elements->setPictures(
				$elementId,
				$absolute,
				$this->options->toPreview,
				$this->options->toDetail,
				$this->options->mainOnlyEmpty
			);
			if ($written['preview']) {
				$targets[] = 'PREVIEW_PICTURE';
			}
			if ($written['detail']) {
				$targets[] = 'DETAIL_PICTURE';
			}
		}

		return RowResult::ok("загружено, $note, -> " . implode(' + ', $targets), $relative);
	}
}
