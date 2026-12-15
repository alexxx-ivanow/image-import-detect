<?php
namespace Abcwww\Imageimport\Service\Image;

use Abcwww\Imageimport\Service\Exception\StorageException;
use Abcwww\Imageimport\Service\Exception\ValidationException;

/**
 * Каталог хранения файлов модуля: загруженные списки и обработанные картинки.
 * Пути в базе хранятся относительно DOCUMENT_ROOT (например /upload/abcwww.imageimport/lists/12.xlsx).
 */
class FileStorage
{
	private string $documentRoot;
	private string $root;

	public function __construct(string $documentRoot, string $relativeDir)
	{
		$this->documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
		$this->root = $this->documentRoot . self::normalizeDir($relativeDir);
		TempFile::setFallbackDirectory($this->root . '/tmp');
	}

	/** Приводит каталог к виду /path/to/dir (со слешем в начале, без слеша в конце). */
	public static function normalizeDir(string $dir): string
	{
		return '/' . trim(str_replace('\\', '/', $dir), '/');
	}

	public function documentRoot(): string
	{
		return $this->documentRoot;
	}

	public function root(): string
	{
		return $this->root;
	}

	/**
	 * Создаёт каталог хранения целиком (корень, lists, processed). Вызывается установкой модуля,
	 * чтобы результат был виден сразу, а не при первом запуске. @throws StorageException
	 */
	public function createStructure(): void
	{
		$this->ensureDirectory($this->root);
		$this->ensureDirectory($this->root . '/lists');
		$this->ensureDirectory($this->root . '/processed');
		$this->ensureDirectory($this->root . '/quality_originals');
		$this->ensureDirectory($this->root . '/tmp');
	}

	/** Каталог оригиналов качества (для отката улучшений). Создаётся при первом обращении. @throws StorageException */
	public function qualityOriginalsDir(): string
	{
		$dir = $this->root . '/quality_originals';
		$this->ensureDirectory($dir);
		return $dir;
	}

	/** Каталог обработанных картинок сессии. Создаётся при первом обращении. @throws StorageException */
	public function sessionDir(int $sessionId): string
	{
		$dir = $this->root . '/processed/' . (int)$sessionId;
		$this->ensureDirectory($dir);
		return $dir;
	}

	/** Относительный путь каталога картинок сессии. */
	public function sessionDirRelative(int $sessionId): string
	{
		return $this->relative($this->root . '/processed/' . (int)$sessionId);
	}

	/** Каталог загруженных файлов списков. @throws StorageException */
	public function listsDir(): string
	{
		$dir = $this->root . '/lists';
		$this->ensureDirectory($dir);
		return $dir;
	}

	/**
	 * Переносит загруженный файл списка в каталог хранения.
	 * @param array{name?:string,tmp_name?:string} $upload элемент $_FILES
	 * @return string относительный путь файла
	 */
	public function saveUpload(array $upload, int $sessionId): string
	{
		$source = (string)($upload['tmp_name'] ?? '');
		if ($source === '' || !$this->isUploaded($source)) {
			throw new ValidationException('Файл не получен');
		}
		$extension = strtolower(pathinfo((string)($upload['name'] ?? ''), PATHINFO_EXTENSION));
		if (!in_array($extension, ['xlsx', 'csv'], true)) {
			throw new ValidationException('Нужен файл .xlsx или .csv');
		}
		$target = $this->listsDir() . '/list_' . (int)$sessionId . '.' . $extension;
		if (!$this->moveUploaded($source, $target)) {
			throw StorageException::fileNotSaved($target);
		}
		return $this->relative($target);
	}

	/** Файл действительно пришёл через POST — защита от чтения произвольных файлов по пути из запроса. */
	protected function isUploaded(string $source): bool
	{
		return is_uploaded_file($source);
	}

	/** Переносит загруженный файл в каталог хранения. */
	protected function moveUploaded(string $source, string $target): bool
	{
		return move_uploaded_file($source, $target);
	}

	public function absolute(string $relative): string
	{
		return $this->documentRoot . '/' . ltrim($relative, '/');
	}

	/** Переводит абсолютный путь внутри DOCUMENT_ROOT в относительный. */
	public function relative(string $path): string
	{
		$path = str_replace('\\', '/', $path);
		if (strpos($path, $this->documentRoot) === 0) {
			return (string)substr($path, strlen($this->documentRoot));
		}
		return $path;
	}

	/** Лежит ли абсолютный путь внутри каталога хранения (защита от путей из базы). */
	public function isInsideRoot(string $absolute): bool
	{
		return strpos(str_replace('\\', '/', $absolute), rtrim($this->root, '/') . '/') === 0;
	}

	/** Удаляет файл списка и обработанные картинки сессии. */
	public function deleteSessionFiles(int $sessionId, ?string $listFile = null): void
	{
		if ($listFile !== null && $listFile !== '') {
			$listAbsolute = $this->absolute($listFile);
			if ($this->isInsideRoot($listAbsolute) && is_file($listAbsolute)) {
				@unlink($listAbsolute);
			}
		}
		self::deleteDirectory($this->root . '/processed/' . (int)$sessionId);
	}

	public static function deleteDirectory(string $dir): bool
	{
		if (!is_dir($dir)) {
			return true;
		}
		$items = @scandir($dir);
		if ($items === false) {
			return false;
		}
		foreach ($items as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}
			$path = $dir . '/' . $item;
			if (is_dir($path) && !is_link($path)) {
				self::deleteDirectory($path);
			} else {
				@unlink($path);
			}
		}
		return (bool)@rmdir($dir);
	}

	/**
	 * Состояние каталога для диагностики: существует ли и можно ли в него писать.
	 * Проверка записи — пробное создание и удаление пустого каталога рядом с корнем.
	 * @return array{root:string,exists:bool,writable:bool,canCreate:bool,owner:string,phpUser:string}
	 */
	public function status(): array
	{
		$exists = is_dir($this->root);
		$parent = dirname($this->root);
		$probe = $parent . '/.abcwii_probe_' . uniqid();
		$canCreate = $exists || ((bool)@mkdir($probe, 0775) && is_dir($probe));
		if (is_dir($probe)) {
			@rmdir($probe);
		}
		return [
			'root' => $this->root,
			'exists' => $exists,
			'writable' => $exists && is_writable($this->root),
			'canCreate' => $canCreate,
			'owner' => self::ownerOf($exists ? $this->root : $parent),
			'phpUser' => StorageException::phpUser(),
		];
	}

	/** @throws StorageException */
	private function ensureDirectory(string $dir): void
	{
		if (is_dir($dir)) {
			if (!is_writable($dir)) {
				throw StorageException::directoryNotWritable($dir);
			}
			return;
		}
		if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
			throw StorageException::directoryNotCreated($dir);
		}
	}

	private static function ownerOf(string $path): string
	{
		$owner = @fileowner($path);
		if ($owner === false) {
			return 'не определён';
		}
		if (function_exists('posix_getpwuid')) {
			$info = posix_getpwuid($owner);
			if (is_array($info) && !empty($info['name'])) {
				return (string)$info['name'];
			}
		}
		return 'uid ' . $owner;
	}
}
