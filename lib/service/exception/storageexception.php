<?php
namespace Abcwww\Imageimport\Service\Exception;

/** Проблемы с каталогом хранения файлов. Сообщения содержат готовую команду для исправления. */
class StorageException extends ImportException
{
	public static function directoryNotCreated(string $directory): self
	{
		$user = self::phpUser();
		return new self(
			'Не удалось создать каталог «' . $directory . '». '
			. 'Создайте его вручную и разрешите запись пользователю, от которого работает PHP: '
			. 'mkdir -p ' . $directory . ' && chown ' . $user . ' ' . $directory
			. ' (либо chmod 777 ' . $directory . '). '
			. 'Если каталог уже существует — проверьте право записи в нём и в родительском каталоге.'
		);
	}

	public static function directoryNotWritable(string $directory): self
	{
		$user = self::phpUser();
		return new self(
			'Каталог «' . $directory . '» недоступен для записи пользователю, от которого работает PHP (' . $user . '). '
			. 'Выполните: chown -R ' . $user . ' ' . $directory . ' (либо chmod -R 777 ' . $directory . ').'
		);
	}

	public static function fileNotSaved(string $file): self
	{
		return new self('Не удалось сохранить файл «' . $file . '» — проверьте права на запись в каталоге.');
	}

	/** Имя пользователя, от которого работает PHP (для подсказок в сообщениях об ошибках). */
	public static function phpUser(): string
	{
		$uid = self::effectiveUid();
		if ($uid !== null) {
			$name = self::userName($uid);
			if ($name !== null) {
				return $name;
			}
			return 'uid ' . $uid;
		}
		return (string)@get_current_user();
	}

	private static function effectiveUid(): ?int
	{
		if (function_exists('posix_geteuid')) {
			return (int)posix_geteuid();
		}
		$status = @file_get_contents('/proc/self/status');
		if (is_string($status) && preg_match('~^Uid:\s+\d+\s+(\d+)~m', $status, $m)) {
			return (int)$m[1];
		}
		return null;
	}

	private static function userName(int $uid): ?string
	{
		if (function_exists('posix_getpwuid')) {
			$info = posix_getpwuid($uid);
			if (is_array($info) && !empty($info['name'])) {
				return (string)$info['name'];
			}
		}
		$passwd = @file_get_contents('/etc/passwd');
		if (is_string($passwd)) {
			foreach (explode("\n", $passwd) as $line) {
				$parts = explode(':', $line);
				if (count($parts) > 2 && (int)$parts[2] === $uid) {
					return $parts[0];
				}
			}
		}
		return null;
	}
}
