<?php
/**
 * Подключается ядром при Loader::includeModule('abcwww.imageimport').
 *
 * Классы модуля лежат в lib/ по пространству имён Abcwww\Imageimport. Автозагрузчик ядра
 * ищет их только на один уровень вглубь (Abcwww\Imageimport\Service\Name -> lib/service/name.php),
 * а в модуле есть вложенные папки (Service\Ai\Http\, Service\Watermark\Ocr\, Service\Exception\),
 * поэтому здесь регистрируется собственный загрузчик: Abcwww\Imageimport\A\B\C -> lib/a/b/c.php.
 */

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
	die();
}

if (!function_exists('abcwwwImageimportAutoload')) {
	/** @param string $className имя класса с пространством имён */
	function abcwwwImageimportAutoload(string $className): bool
	{
		$prefix = 'Abcwww\\Imageimport\\';
		if (strncmp($className, $prefix, strlen($prefix)) !== 0) {
			return false;
		}
		// имена папок и файлов в модуле — в нижнем регистре
		$file = __DIR__ . '/lib/' . str_replace('\\', '/', strtolower(substr($className, strlen($prefix)))) . '.php';
		if (!is_file($file)) {
			return false;
		}
		require_once $file;
		return true;
	}

	// первым в очереди: обработчик чужие классы отклоняет сразу и ядру не мешает
	spl_autoload_register('abcwwwImageimportAutoload', true, true);
}
