<?php
namespace Abcwww\Imageimport\Service\Ai;

use Abcwww\Imageimport\Service\Image\ImageProcessor;
use Abcwww\Imageimport\Service\Image\TempFile;

/** Картинка, подготовленная к отправке провайдеру: уменьшенная копия JPEG на диске и её base64. */
final class ImagePayload
{
	private string $path;
	private string $base64;

	private function __construct(string $path, string $base64)
	{
		$this->path = $path;
		$this->base64 = $base64;
	}

	public function path(): string
	{
		return $this->path;
	}

	public function base64(): string
	{
		return $this->base64;
	}

	public function mime(): string
	{
		return 'image/jpeg';
	}

	/** Уменьшает картинку до $maxSide по ширине — чтобы не гонять мегабайты по сети. */
	public static function fromImage(string $imagePath, int $maxSide = 1280): self
	{
		$source = @imagecreatefromstring((string)file_get_contents($imagePath));
		if (!$source instanceof \GdImage) {
			throw new AiProviderException('Не удалось прочитать изображение для AI-проверки');
		}
		$source = ImageProcessor::flattenOnWhite($source);
		$scaled = imagescale($source, min($maxSide, imagesx($source)));
		imagedestroy($source);
		if (!$scaled instanceof \GdImage) {
			throw new AiProviderException('Не удалось уменьшить изображение для AI-проверки');
		}
		$tmp = TempFile::create('abcwii_ai_', 'jpg');
		imagejpeg($scaled, $tmp, 85);
		imagedestroy($scaled);
		return new self($tmp, base64_encode((string)file_get_contents($tmp)));
	}

	public function dispose(): void
	{
		if ($this->path !== '') {
			@unlink($this->path);
			$this->path = '';
		}
	}
}
