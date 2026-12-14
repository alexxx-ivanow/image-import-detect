<?php
namespace Abcwww\Imageimport\Ui;

use Abcwww\Imageimport\Access\AccessService;
use Abcwww\Imageimport\Config\ModuleOptions;
use Abcwww\Imageimport\Controller\AdminController;
use Abcwww\Imageimport\Repository\ImportItemTable;
use Abcwww\Imageimport\Repository\ImportSessionTable;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Web\Json;

/** Помощники для страниц админки: экранирование, стили, подписи статусов. */
final class AdminPage
{
	/** @param mixed $value */
	public static function escape($value): string
	{
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/** Общие стили страниц модуля. */
	public static function styles(): string
	{
		return implode("\n", [
			'.abcwii-wrap{max-width:1200px;}',
			'.abcwii-box{background:#fff;border:1px solid #d6d6d6;border-radius:4px;padding:16px 18px;margin-bottom:16px;}',
			'.abcwii-box h3{margin:0 0 12px;font-size:15px;}',
			'.abcwii-row{margin-bottom:10px;}',
			'.abcwii-row label{display:inline-block;margin-right:24px;}',
			'.abcwii-group{border:1px solid #d0d0d0;border-radius:4px;margin:0 0 14px;padding:8px 14px 4px;}',
			'.abcwii-group legend{font-weight:bold;font-size:13px;padding:0 6px;}',
			'.abcwii-gap{margin-top:36px;}',
			'.abcwii-hint{font-size:11px;color:#888;}',
			'.abcwii-settings-link{padding:10px 18px;} .abcwii-settings-link a{font-weight:bold;}',
			'.abcwii-actions{margin-top:12px;}',
			'.abcwii-actions .adm-btn,.abcwii-actions .adm-btn-save{margin-right:10px;}',
			'.abcwii-progress{height:18px;background:#e8e8e8;border-radius:9px;overflow:hidden;display:none;}',
			'.abcwii-progress>div{height:100%;width:0;background:#408a53;transition:width .2s;}',
			'.abcwii-stat{margin:10px 0;font-size:13px;display:none;}',
			'.abcwii-stat b.ok{color:#1d7d3c;}.abcwii-stat b.rejected{color:#b03a2e;}.abcwii-stat b.error{color:#8e44ad;}.abcwii-stat b.skip{color:#7f8c8d;}',
			'.abcwii-results{width:100%;border-collapse:collapse;font-size:12px;display:none;}',
			'.abcwii-results th,.abcwii-results td{border:1px solid #dcdcdc;padding:4px 8px;text-align:left;vertical-align:top;}',
			'.abcwii-results th{background:#f2f2f2;}',
			'.abcwii-table{width:100%;border-collapse:collapse;font-size:12px;}',
			'.abcwii-table th,.abcwii-table td{border:1px solid #dcdcdc;padding:5px 8px;text-align:left;vertical-align:top;}',
			'.abcwii-table th{background:#f2f2f2;}',
			'.abcwii-table td.num{text-align:right;white-space:nowrap;}',
			'.abcwii-table form{display:inline;}',
			'.abcwii-st-OK{color:#1d7d3c;font-weight:bold;}.abcwii-st-REJECTED{color:#b03a2e;font-weight:bold;}',
			'.abcwii-st-ERROR{color:#8e44ad;font-weight:bold;}.abcwii-st-SKIP{color:#7f8c8d;font-weight:bold;}',
			'.abcwii-st-PENDING,.abcwii-st-PROCESSING{color:#7f8c8d;}',
			'.abcwii-notice{background:#fff7e0;border:1px solid #e6d28a;padding:8px 12px;border-radius:4px;font-size:12px;margin-top:12px;display:none;}',
			'.abcwii-notice ul{margin:4px 0 0 18px;}',
			'.abcwii-ok{background:#eaf6ec;border:1px solid #9fd3aa;padding:8px 12px;border-radius:4px;font-size:12px;margin:0 0 12px;}',
			'.abcwii-warn{background:#fff7e0;border:1px solid #e6d28a;padding:8px 12px;border-radius:4px;font-size:12px;margin:0 0 12px;}',
			'.abcwii-error{background:#fdecea;border:1px solid #e8a59c;padding:8px 12px;border-radius:4px;font-size:12px;margin:0 0 12px;}',
			'.abcwii-diag-ok{color:#1d7d3c;font-weight:bold;}.abcwii-diag-warning{color:#9a6b00;font-weight:bold;}.abcwii-diag-error{color:#b03a2e;font-weight:bold;}',
			'.abcwii-spin{display:none;position:relative;top:2px;margin-right:6px;}',
			'.abcwii-spinner{display:inline-block;width:14px;height:14px;border:2px solid #bbb;border-top-color:#408a53;border-radius:50%;animation:abcwii-rot .8s linear infinite;}',
			'@keyframes abcwii-rot{to{transform:rotate(360deg);}}',
			// заглушка «идёт обработка»: полупрозрачный слой с крупным кружком поверх контейнера (качество, импорт)
			'.abcwii-loading-host{position:relative;}',
			'.abcwii-loading-overlay{position:absolute;left:0;top:0;right:0;bottom:0;background:rgba(255,255,255,.75);z-index:10;'
				.'display:none;align-items:center;justify-content:center;flex-direction:column;gap:10px;}',
			'.abcwii-loading-overlay.abcwii-loading-on{display:flex;}',
			'.abcwii-loading-overlay .abcwii-loading-spinner{display:inline-block;width:32px;height:32px;'
				.'border:4px solid #bbb;border-top-color:#408a53;border-radius:50%;animation:abcwii-rot .8s linear infinite;}',
			'.abcwii-loading-overlay .abcwii-loading-text{font-size:13px;color:#555;}',
			'.abcwii-filter{margin-bottom:12px;font-size:13px;}',
			'.abcwii-pager{margin:12px 0;font-size:13px;}',
			'.abcwii-pager a,.abcwii-pager span{margin-right:8px;}',
			'.abcwii-settings{max-width:900px;font-size:13px;}',
			'.abcwii-settings fieldset{border:1px solid #d0d0d0;border-radius:4px;margin:0 0 16px;padding:10px 16px 6px;}',
			'.abcwii-settings legend{font-weight:bold;font-size:14px;padding:0 6px;}',
			'.abcwii-settings .abcwii-row{display:flex;align-items:flex-start;gap:16px;}',
			'.abcwii-settings .abcwii-label{flex:0 0 340px;padding-top:3px;}',
			'.abcwii-settings .abcwii-field{flex:1 1 auto;}',
			'.abcwii-settings input[type=text],.abcwii-settings input[type=password],.abcwii-settings input[type=number],.abcwii-settings select,.abcwii-settings textarea{box-sizing:border-box;width:100%;max-width:440px;}',
			// одинаковый явный вид для текстовых и числовых полей; !important — потому что свой CSS
			// админки Битрикса стилизует только text и выбивает свои значения браузеру у number
			'.abcwii-settings input[type=text],.abcwii-settings input[type=password],.abcwii-settings input[type=number]'
				. '{height:30px!important;padding:0 8px!important;font:13px/30px Arial,Helvetica,sans-serif!important;color:#000!important;'
				. 'background:#fff!important;border:1px solid #7e8993!important;border-radius:2px!important;outline:none;'
				. '-webkit-appearance:none;appearance:none;}',
			'.abcwii-settings input[type=text]:focus,.abcwii-settings input[type=password]:focus,.abcwii-settings input[type=number]:focus'
				. '{border-color:#408a53!important;}',
			'.abcwii-settings input[type=number]::-webkit-outer-spin-button,.abcwii-settings input[type=number]::-webkit-inner-spin-button'
				. '{-webkit-appearance:none!important;margin:0!important;}',
			'.abcwii-settings input[type=number]{-moz-appearance:textfield!important;appearance:textfield!important;}',
			'.abcwii-settings textarea{height:70px;font-family:Consolas,Menlo,monospace;font-size:12px;}',
			'.abcwii-settings select[multiple]{height:110px;}',
		]);
	}

	// ------------------------------------------------------------ общие действия страниц

	/**
	 * Доступ к инструменту: администраторы, группы с правом на модуль не ниже R и группы из настроек модуля.
	 * Остальным ядро показывает форму авторизации с сообщением об отказе.
	 */
	public static function guardAccess(ModuleOptions $config): void
	{
		global $APPLICATION;
		$user = CurrentUser::get();
		$allowed = AccessService::canUse(
			$user->isAdmin(),
			(string)$APPLICATION->GetGroupRight(ModuleOptions::MODULE_ID),
			$user->getUserGroups(),
			$config->accessGroups()
		);
		if (!$allowed) {
			$APPLICATION->AuthForm('Доступ к импорту фото товаров запрещён. Обратитесь к администратору.');
		}
	}

	/**
	 * Выполняет действие контроллера и возвращает массив для JSON-ответа.
	 * Предупреждения PHP, попавшие в вывод, отбрасываются и не портят JSON.
	 * @param array $data поля запроса
	 * @param array $files загруженные файлы ($_FILES)
	 */
	public static function handleAction(AdminController $controller, string $action, array $data, array $files = []): array
	{
		ob_start();
		try {
			return $controller->handle($action, $data, $files);
		} catch (\Throwable $e) {
			return ['error' => $e->getMessage()];
		} finally {
			ob_end_clean();
		}
	}

	/** Отправляет JSON и завершает запрос. */
	public static function respondJson(array $data): void
	{
		global $APPLICATION;
		$APPLICATION->RestartBuffer();
		header('Content-Type: application/json; charset=UTF-8');
		echo Json::encode($data);
		die();
	}

	/** Отправляет файл для скачивания и завершает запрос. */
	public static function download(string $content, string $fileName, string $contentType): void
	{
		global $APPLICATION;
		$APPLICATION->RestartBuffer();
		header('Content-Type: ' . $contentType);
		header('Content-Disposition: attachment; filename="' . $fileName . '"');
		header('Content-Length: ' . strlen($content));
		echo $content;
		die();
	}

	// ------------------------------------------------------------ подписи и даты

	/** Русская подпись статуса строки. */
	public static function itemStatusLabel(string $status): string
	{
		$labels = [
			ImportItemTable::STATUS_OK => 'OK',
			ImportItemTable::STATUS_REJECTED => 'REJECTED',
			ImportItemTable::STATUS_SKIP => 'SKIP',
			ImportItemTable::STATUS_ERROR => 'ERROR',
			ImportItemTable::STATUS_PENDING => 'Ожидает',
			ImportItemTable::STATUS_PROCESSING => 'В работе',
		];
		return $labels[$status] ?? $status;
	}

	/** Русская подпись статуса сессии. */
	public static function sessionStatusLabel(string $status): string
	{
		$labels = [
			ImportSessionTable::STATUS_NEW => 'Не начинался',
			ImportSessionTable::STATUS_PROCESSING => 'Не завершён',
			ImportSessionTable::STATUS_DONE => 'Завершён',
		];
		return $labels[$status] ?? $status;
	}

	/**
	 * Дату показывает как «DD.MM.YYYY HH:MM». Принимает строку из БД (Y-m-d H:i:s),
	 * дату из ORM (DD.MM.YYYY HH:MI:SS) и пустое значение; неизвестный формат — как есть.
	 */
	public static function formatDate(string $date): string
	{
		$date = trim($date);
		foreach (['d.m.Y H:i:s', 'd.m.Y H:i', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
			$parsed = \DateTimeImmutable::createFromFormat($format, $date);
			if ($parsed !== false) {
				return $parsed->format('d.m.Y H:i');
			}
		}
		return $date;
	}
}
