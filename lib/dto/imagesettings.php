<?php
namespace Abcwww\Imageimport\Dto;

/** Технические параметры обработки картинок (берутся из настроек модуля). */
final class ImageSettings
{
	/** Минимальная ширина картинки, px. */
	public int $minWidth = 800;
	public int $jpegQuality = 92;

	/** Допуск цвета фона при обрезке полей (0..255 по максимальному каналу). */
	public int $trimBgTol = 22;
	/** Резать, только если поле больше этой доли стороны. */
	public float $trimMinMargin = 0.06;
	/** Доля отступа вокруг предмета после обрезки. */
	public float $trimPadding = 0.04;

	/** Лимит размера скачиваемого файла, байт. */
	public int $maxBytes = 15728640;
	/** Защита от decompression bomb. */
	public int $maxPixels = 50000000;
	public int $downloadTimeout = 30;
}
