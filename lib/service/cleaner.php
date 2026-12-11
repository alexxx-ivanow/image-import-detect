<?php
namespace Abcwww\Imageimport\Service;

use Abcwww\Imageimport\Dto\CleanupResult;

/** Очистка каталога хранения: удаляет старые файлы, свежие не трогает. */
final class Cleaner
{
	/**
	 * @param string $directory корень каталога хранения
	 * @param int $protectSeconds файлы, изменённые позже, чем столько секунд назад, не удаляются
	 */
	public function run(string $directory, int $protectSeconds): CleanupResult
	{
		$result = new CleanupResult();
		if (!is_dir($directory)) {
			return $result;
		}

		$protectedAfter = time() - max(0, $protectSeconds);
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($iterator as $item) {
			/** @var \SplFileInfo $item */
			$path = $item->getPathname();
			if ($item->isDir() && !$item->isLink()) {
				@rmdir($path);                   // удаляется только пустой каталог
				continue;
			}
			if ($item->getMTime() > $protectedAfter) {
				continue;
			}
			$size = (int)$item->getSize();       // размер узнаём до удаления
			if (@unlink($path)) {
				$result->deleted++;
				$result->freedBytes += $size;
			}
		}
		return $result;
	}
}
