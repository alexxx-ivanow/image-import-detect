<?php
namespace Abcwww\Imageimport\Access;

/** Проверка доступа к инструменту импорта. Правило одно — для страниц админки и для пункта меню. */
final class AccessService
{
	/** Группа «Администраторы» в Битриксе всегда имеет ID 1. */
	public const ADMIN_GROUP_ID = 1;

	/** Минимальное право на модуль в правах групп пользователей, при котором импорт доступен. */
	public const MIN_MODULE_RIGHT = 'R';

	/**
	 * Доступ есть у:
	 *  - администраторов;
	 *  - групп с правом на модуль не ниже R (Настройки > Пользователи > Группы пользователей > Права на доступ к модулям);
	 *  - групп, выбранных в настройках модуля.
	 *
	 * @param string $moduleRight право текущего пользователя на модуль: D, R, W или X
	 * @param int[] $userGroups группы текущего пользователя
	 * @param int[] $allowedGroups группы из настроек модуля
	 */
	public static function canUse(bool $isAdmin, string $moduleRight, array $userGroups, array $allowedGroups): bool
	{
		if ($isAdmin || $moduleRight >= self::MIN_MODULE_RIGHT) {
			return true;
		}
		$groups = array_map('intval', $userGroups);
		if (in_array(self::ADMIN_GROUP_ID, $groups, true)) {
			return true;
		}
		return array_intersect($groups, array_map('intval', $allowedGroups)) !== [];
	}
}
