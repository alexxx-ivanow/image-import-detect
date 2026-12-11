<?php
namespace Abcwww\Imageimport\Service\Image;

use Abcwww\Imageimport\Service\Exception\StorageException;

/** Временные файлы модуля: уникальное имя с нужным расширением и без мусора во временном каталоге. */
final class TempFile
{
	/**
	 * Запасной каталог внутри сайта (задаёт FileStorage): <корень хранения>/tmp.
	 * Нужен на хостингах с open_basedir — там PHP не может писать в системный /tmp,
	 * хотя каталог хранения модуля доступен.
	 */
	private static string $fallbackDirectory = '';

	public static function setFallbackDirectory(string $directory): void
	{
		self::$fallbackDirectory = rtrim(str_replace('\\', '/', $directory), '/');
	}

	/**
	 * Создаёт пустой файл и возвращает его путь с расширением.
	 * tempnam() не умеет задавать расширение, а простая дописка «.jpg» к его результату
	 * оставляет во временном каталоге пустой файл-близнец.
	 * @throws StorageException временный каталог недоступен для записи
	 */
	public static function create(string $prefix, string $extension): string
	{
		$extension = '.' . ltrim($extension, '.');
		$directory = (string)sys_get_temp_dir();
		$base = $directory === '' ? false : @tempnam($directory, $prefix);
		if (is_string($base) && $base !== '' && is_writable($base) && @file_put_contents($base, 'x') === 1) {
			// Windows даёт tempnam() имя вида abc123.tmp — расширение заменяем, а не дописываем вторым
			$target = (string)preg_replace('/\.tmp$/i', '', $base) . $extension;
			return @rename($base, $target) ? $target : $base;
		}
		if (is_string($base) && $base !== '') {
			@unlink($base);
		}
		return self::createInFallback($prefix, $extension, $directory);
	}

	/** @throws StorageException */
	private static function createInFallback(string $prefix, string $extension, string $systemDirectory): string
	{
		$directory = self::$fallbackDirectory;
		if ($directory !== '' && !is_dir($directory)) {
			@mkdir($directory, 0775, true);
		}
		$target = $directory . '/' . $prefix . str_replace('.', '', uniqid('', true)) . $extension;
		$created = $directory !== '' && is_dir($directory) && is_writable($directory)
			&& @touch($target) && is_file($target);
		if (!$created) {
			throw new StorageException(
				'Не удалось создать временный файл: системный каталог «' . $systemDirectory . '» недоступен для записи PHP'
				. ($directory !== '' ? ', запасной «' . $directory . '» — тоже' : '')
				. '. Проверьте open_basedir и права записи.'
			);
		}
		return $target;
	}
}
