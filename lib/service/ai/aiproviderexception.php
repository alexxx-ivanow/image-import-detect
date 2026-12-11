<?php
namespace Abcwww\Imageimport\Service\Ai;

/** Ошибка AI-провайдера: API вернул ошибку или ответил не тем форматом. Расширяется транспортными исключениями. */
class AiProviderException extends \Abcwww\Imageimport\Service\Exception\ImportException
{
}
