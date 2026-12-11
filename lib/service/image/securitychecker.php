<?php
namespace Abcwww\Imageimport\Service\Image;

use Abcwww\Imageimport\Dto\ImageSettings;

/** Проверка скачанного файла до декодирования: реальный MIME, размер, сигнатуры кода. */
final class SecurityChecker
{
	/** Сигнатуры исполняемого кода внутри файла (полиглоты, вставки в EXIF/комментарии). */
	private const CODE_SIGNATURES = '~(<\?php|<\?=|<script|\beval\s*\(|base64_decode\s*\(|\bsystem\s*\(|\bshell_exec\s*\(|\bpassthru\s*\(|<svg|javascript:)~i';

	public const DEFAULT_MIME = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

	/** @var string[] */
	private array $allowedMime;
	private int $maxPixels;

	/** @param string[]|null $allowedMime */
	public function __construct(ImageSettings $settings, ?array $allowedMime = null)
	{
		$this->allowedMime = $allowedMime ?? self::DEFAULT_MIME;
		$this->maxPixels = $settings->maxPixels;
	}

	/** Возвращает текст причины или null, если файл чистый. */
	public function check(string $binary): ?string
	{
		$mime = (string)(new \finfo(FILEINFO_MIME_TYPE))->buffer($binary);
		if (!in_array($mime, $this->allowedMime, true)) {
			return 'недопустимый MIME ' . $mime;
		}

		$info = @getimagesizefromstring($binary);
		if (!$info) {
			return 'не является корректным изображением';
		}
		if ($info['mime'] !== $mime) {
			return 'MIME не совпадает (' . $info['mime'] . ' vs ' . $mime . ')';
		}
		if ($info[0] * $info[1] > $this->maxPixels) {
			return 'слишком много пикселей (decompression bomb)';
		}

		if (preg_match(self::CODE_SIGNATURES, $binary, $m)) {
			return 'найден подозрительный код: ' . substr($m[0], 0, 20);
		}

		return null;
	}
}
