<?php
// Форма настроек модуля (lib/config/optionsform.php)
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_SAVED'] = 'Настройки сохранены';
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_PROVIDER'] = 'Выбран неизвестный AI-провайдер';
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_REGEX'] = 'Регулярное выражение водяных знаков содержит ошибку:';
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_STORAGE'] = 'Каталог хранения нужно указать от корня сайта, например /upload/abcwww.imageimport/';
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_LANGS'] = 'Языки tesseract указываются через «+», например eng+tur+rus';
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_PROXY_HOST'] = 'Прокси включён, но не указан хост прокси-сервера';
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_PROXY_PORT'] = 'Порт прокси-сервера — число от 1 до 65535';
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_ERROR_PROXY_TYPE'] = 'Выбран неизвестный тип прокси';

$MESS['ABCWWW_IMAGEIMPORT_SECTION_IMPORT'] = 'Импорт по умолчанию';
$MESS['ABCWWW_IMAGEIMPORT_SECTION_TRIM'] = 'Обрезка полей';
$MESS['ABCWWW_IMAGEIMPORT_SECTION_QUALITY'] = 'Качество изображений: пороги зон';
$MESS['ABCWWW_IMAGEIMPORT_QUALITY_ENHANCE_TITLE'] = 'Улучшение изображений (GenAPI, Real-ESRGAN)';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_KEY'] = 'API-ключ GenAPI';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_KEY_HINT'] = 'Выдаётся в личном кабинете gen-api.ru. Без ключа улучшение недоступно, локальная GD-коррекция работает.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_SCALE'] = 'Масштаб апскейла';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_SCALE_HINT'] = '2 или 4 — во сколько раз увеличивается изображение.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_MODEL'] = 'Модель апскейла';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_MODEL_HINT'] = 'Например RealESRGAN_x4plus.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_FACE'] = 'Улучшение лиц';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_FACE_HINT'] = 'Face restoration — включать для фото людей, для товаров обычно не нужен.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_TIMEOUT'] = 'Таймаут запроса, секунд';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_GENAPI_TIMEOUT_HINT'] = 'От 60 до 120: обработка одной картинки занимает десятки секунд.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_MIN_WIDTH'] = 'Минимальная ширина, px';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_MIN_WIDTH_HINT'] = 'Меньше — вердикт «Отклонить».';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_SHARPNESS_OK'] = 'Резкость: граница OK';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_SHARPNESS_OK_HINT'] = 'Дисперсия Лапласиана. Выше — OK, ниже — правка GD, ещё ниже — AI, ниже reject-границы — «Отклонить».';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_SHARPNESS_FIX'] = 'Резкость: граница правки GD';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_SHARPNESS_FIX_HINT'] = 'Коридор между OK-границей и этой — fix_local, ниже — enhance.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_SHARPNESS_REJECT'] = 'Резкость: граница «Отклонить»';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_SHARPNESS_REJECT_HINT'] = 'Ниже — расфокус без деталей, улучшение бессмысленно.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_NOISE_OK'] = 'Шум: граница OK';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_NOISE_OK_HINT'] = 'Средняя разница со сглаженной копией. Ниже — OK.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_NOISE_FIX'] = 'Шум: граница правки GD';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_NOISE_FIX_HINT'] = 'Выше этой границы — enhance (AI).';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_CLIPPED_OK_PCT'] = 'Выбитые пиксели: граница OK, %';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_CLIPPED_OK_PCT_HINT'] = 'Доля пикселей ярче 245 или темнее 10.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_CLIPPED_FIX_PCT'] = 'Выбитые пиксели: граница правки GD, %';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_CLIPPED_FIX_PCT_HINT'] = 'Выше этой границы — enhance (AI).';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_CONTRAST_OK'] = 'Контраст: граница OK';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_CONTRAST_OK_HINT'] = 'Среднеквадратичное отклонение яркости. Выше — OK.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_CONTRAST_FIX'] = 'Контраст: граница правки GD';
$MESS['ABCWWW_IMAGEIMPORT_OPT_QUALITY_CONTRAST_FIX_HINT'] = 'Ниже этой границы — enhance (AI).';
$MESS['ABCWWW_IMAGEIMPORT_SECTION_OCR'] = 'Водяные знаки: Tesseract (OCR)';
$MESS['ABCWWW_IMAGEIMPORT_SECTION_AI'] = 'Водяные знаки: AI-провайдер';
$MESS['ABCWWW_IMAGEIMPORT_SECTION_STORAGE'] = 'Хранение файлов';
$MESS['ABCWWW_IMAGEIMPORT_SECTION_ACCESS'] = 'Доступ';

$MESS['ABCWWW_IMAGEIMPORT_PROVIDER_GIGACHAT'] = 'GigaChat';
$MESS['ABCWWW_IMAGEIMPORT_PROVIDER_OPENAI'] = 'OpenAI-совместимый API (OpenAI, VseGPT, OpenRouter и другие шлюзы)';
$MESS['ABCWWW_IMAGEIMPORT_PROVIDER_ANTHROPIC'] = 'Anthropic Claude';

$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_SAVE'] = 'Сохранить';
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_DIAGNOSE'] = 'Сохранить и проверить окружение';
$MESS['ABCWWW_IMAGEIMPORT_OPTIONS_DIAGNOSE_AI'] = 'включая пробный запрос к AI (тратит запросы API)';
$MESS['ABCWWW_IMAGEIMPORT_DIAGNOSTICS_TITLE'] = 'Проверка окружения';
$MESS['ABCWWW_IMAGEIMPORT_DIAGNOSTICS_CHECK'] = 'Проверка';
$MESS['ABCWWW_IMAGEIMPORT_DIAGNOSTICS_RESULT'] = 'Результат';

$MESS['ABCWWW_IMAGEIMPORT_OPT_FLAG_YES'] = 'да';
$MESS['ABCWWW_IMAGEIMPORT_OPT_NO_GROUPS'] = 'В системе нет групп пользователей, кроме служебных.';

// Импорт по умолчанию
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_MIN_WIDTH'] = 'Минимальная ширина картинки по умолчанию, px';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_MIN_WIDTH_HINT'] = 'Картинка уже — отклоняется. Высота значения не имеет.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_TO_PREVIEW'] = 'По умолчанию: записывать в PREVIEW_PICTURE (анонс)';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_TO_DETAIL'] = 'По умолчанию: записывать в DETAIL_PICTURE (детальная)';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_TO_PREVIEW_HINT'] = 'Эти галки подставляются в форму нового импорта; в каждом запуске их можно поменять.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_TO_DETAIL_HINT'] = 'Эти галки подставляются в форму нового импорта; в каждом запуске их можно поменять.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_TO_PROPERTY'] = 'По умолчанию: записывать в свойство';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_TO_PROPERTY_HINT'] = 'Картинка добавляется в конец множественного свойства (существующие фото не затрагиваются).';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_PROPERTY_CODE'] = 'Код свойства по умолчанию';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_PROPERTY_CODE_HINT'] = 'Символьный код множественного свойства типа «файл», например MORE_PHOTO.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_DRY_RUN'] = 'По умолчанию включён dry-run';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DEFAULT_DRY_RUN_HINT'] = 'Пробный прогон: проверки выполняются, в товары ничего не пишется.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_JPEG_QUALITY'] = 'Качество JPEG при сохранении';
$MESS['ABCWWW_IMAGEIMPORT_OPT_JPEG_QUALITY_HINT'] = 'От 40 до 100.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_MAX_FILE_SIZE_MB'] = 'Лимит размера скачиваемого файла, МБ';
$MESS['ABCWWW_IMAGEIMPORT_OPT_MAX_FILE_SIZE_MB_HINT'] = 'Более крупные файлы не скачиваются: строка получает статус ERROR.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DOWNLOAD_TIMEOUT'] = 'Таймаут скачивания картинки, секунд';
$MESS['ABCWWW_IMAGEIMPORT_OPT_DOWNLOAD_TIMEOUT_HINT'] = 'Медленный сайт-источник: строка получает статус ERROR, её можно повторить кнопкой «Повторить ошибки».';
$MESS['ABCWWW_IMAGEIMPORT_OPT_BATCH_SIZE'] = 'Строк за один шаг обработки';
$MESS['ABCWWW_IMAGEIMPORT_OPT_BATCH_SIZE_HINT'] = 'Обработка идёт порциями, чтобы не упереться в таймаут PHP. С включённой AI-проверкой порция выполняется дольше: при ошибках AJAX уменьшите значение.';

// Обрезка полей
$MESS['ABCWWW_IMAGEIMPORT_OPT_TRIM_BG_TOL'] = 'Допуск цвета фона';
$MESS['ABCWWW_IMAGEIMPORT_OPT_TRIM_BG_TOL_HINT'] = 'От 0 до 255 по каждому каналу. Фон определяется по четырём углам картинки; если фон неоднородный, картинка не обрезается.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_TRIM_MIN_MARGIN_PCT'] = 'Минимальное поле, %';
$MESS['ABCWWW_IMAGEIMPORT_OPT_TRIM_MIN_MARGIN_PCT_HINT'] = 'Обрезка, только если пустое поле больше этой доли стороны.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_TRIM_PADDING_PCT'] = 'Отступ после обрезки, %';
$MESS['ABCWWW_IMAGEIMPORT_OPT_TRIM_PADDING_PCT_HINT'] = 'Какой процент стороны предмета оставить вокруг него полями.';

// Tesseract
$MESS['ABCWWW_IMAGEIMPORT_OPT_OCR_ENABLED'] = 'Проверять водяные знаки через Tesseract';
$MESS['ABCWWW_IMAGEIMPORT_OPT_OCR_ENABLED_HINT'] = 'Работает раньше AI и бесплатно: явные знаки отсекаются, до AI доходят только спорные картинки.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_TESSERACT_PATH'] = 'Путь к tesseract';
$MESS['ABCWWW_IMAGEIMPORT_OPT_TESSERACT_PATH_HINT'] = 'Обычно достаточно имени «tesseract». Если бинарник не в PATH — полный путь, например /usr/bin/tesseract.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_TESSERACT_LANGS'] = 'Языки распознавания';
$MESS['ABCWWW_IMAGEIMPORT_OPT_TESSERACT_LANGS_HINT'] = 'Через «+». Языки должны быть установлены на сервере: apt install tesseract-ocr-rus tesseract-ocr-tur.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_OCR_DEEP'] = 'Тщательный режим OCR';
$MESS['ABCWWW_IMAGEIMPORT_OPT_OCR_DEEP_HINT'] = 'Добавляет контрастные копии и вырезки углов. В несколько раз медленнее; рассчитан на мелкие и полупрозрачные знаки.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_WM_REGEX'] = 'Регулярка водяных знаков';
$MESS['ABCWWW_IMAGEIMPORT_OPT_WM_REGEX_HINT'] = 'Ищет домены, © и названия фотостоков в распознанном тексте.';

// AI
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_ENABLED'] = 'Разрешить AI-проверку';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_ENABLED_HINT'] = 'Общий выключатель: блокирует AI, не удаляя ключи.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROVIDER'] = 'AI-провайдер';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROVIDER_HINT'] = 'Используется тот провайдер, который выбран здесь; настройки остальных на работу не влияют.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_TIMEOUT'] = 'Таймаут запроса к AI, секунд';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_TIMEOUT_HINT'] = 'На каждую картинку уходит до четырёх запросов: получить токен (редко), загрузить файл, вопрос модели, удалить файл.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_GIGACHAT_KEY'] = 'Ключ GigaChat';
$MESS['ABCWWW_IMAGEIMPORT_OPT_GIGACHAT_KEY_HINT'] = 'Authorization key из личного кабинета GigaChat.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_GIGACHAT_MODEL'] = 'Модель GigaChat';
$MESS['ABCWWW_IMAGEIMPORT_OPT_GIGACHAT_MODEL_HINT'] = 'Нужна модель с поддержкой изображений.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_GIGACHAT_CA_BUNDLE'] = 'Файл сертификата для GigaChat';
$MESS['ABCWWW_IMAGEIMPORT_OPT_GIGACHAT_CA_BUNDLE_HINT'] = 'Пусто — сертификат НУЦ Минцифры из поставки модуля. Свой файл нужен, только если сертификаты перевыпустили.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_OPENAI_KEY'] = 'Ключ API';
$MESS['ABCWWW_IMAGEIMPORT_OPT_OPENAI_KEY_HINT'] = 'Ключ шлюза или OpenAI. Из России API OpenAI напрямую недоступен — нужен шлюз и его адрес ниже.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_OPENAI_MODEL'] = 'Модель';
$MESS['ABCWWW_IMAGEIMPORT_OPT_OPENAI_MODEL_HINT'] = 'Модель с поддержкой изображений.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_OPENAI_BASE_URL'] = 'Адрес API';
$MESS['ABCWWW_IMAGEIMPORT_OPT_OPENAI_BASE_URL_HINT'] = 'Для OpenAI — https://api.openai.com/v1, для шлюзов — их адрес.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_ANTHROPIC_KEY'] = 'Ключ API';
$MESS['ABCWWW_IMAGEIMPORT_OPT_ANTHROPIC_KEY_HINT'] = 'Ключ Anthropic или шлюза. Из России API Anthropic напрямую недоступен — нужен шлюз и его адрес ниже.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_ANTHROPIC_MODEL'] = 'Модель';
$MESS['ABCWWW_IMAGEIMPORT_OPT_ANTHROPIC_MODEL_HINT'] = 'Модель с поддержкой изображений.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_ANTHROPIC_BASE_URL'] = 'Адрес API';
$MESS['ABCWWW_IMAGEIMPORT_OPT_ANTHROPIC_BASE_URL_HINT'] = 'Для Anthropic — https://api.anthropic.com/v1.';

// Прокси для AI
$MESS['ABCWWW_IMAGEIMPORT_PROXY_TITLE'] = 'Прокси для запросов к AI (общий для всех провайдеров)';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_ENABLED'] = 'Отправлять запросы к AI через прокси';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_ENABLED_HINT'] = 'Нужен, когда API провайдера недоступен с сервера напрямую. На скачивание картинок с сайтов-источников прокси не влияет.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_TYPE'] = 'Тип прокси';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_TYPE_HINT'] = 'HTTP — обычный прокси, HTTPS — прокси с TLS-соединением к самому прокси, SOCKS5 — для туннелей вида ssh -D.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_HOST'] = 'Хост прокси';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_HOST_HINT'] = 'Имя или IP прокси-сервера.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_PORT'] = 'Порт прокси';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_PORT_HINT'] = 'От 1 до 65535, например 3128 для squid, 1080 для SOCKS5.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_USER'] = 'Логин прокси (если есть)';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_USER_HINT'] = 'Пусто — подключение без аутентификации. Аутентификация — Basic.';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_PASSWORD'] = 'Пароль прокси (если есть)';
$MESS['ABCWWW_IMAGEIMPORT_OPT_AI_PROXY_PASSWORD_HINT'] = '';

// Хранение
$MESS['ABCWWW_IMAGEIMPORT_OPT_STORAGE_DIR'] = 'Каталог хранения файлов';
$MESS['ABCWWW_IMAGEIMPORT_OPT_STORAGE_DIR_HINT'] = 'От корня сайта. PHP должен иметь право записи в этот каталог — это показывает «Сохранить и проверить окружение».';
$MESS['ABCWWW_IMAGEIMPORT_OPT_CLEANUP_PROTECT_MINUTES'] = 'Защита свежих файлов при очистке, минут';
$MESS['ABCWWW_IMAGEIMPORT_OPT_CLEANUP_PROTECT_MINUTES_HINT'] = 'Кнопка «Очистить каталог импорта» не трогает файлы моложе этого срока, чтобы не мешать идущей обработке.';

// Доступ
$MESS['ABCWWW_IMAGEIMPORT_OPT_ACCESS_GROUPS'] = 'Группы пользователей с доступом';
$MESS['ABCWWW_IMAGEIMPORT_OPT_ACCESS_GROUPS_HINT'] = 'Доступ есть у администраторов и у групп с правом на модуль не ниже R (Настройки > Пользователи > Группы пользователей). Здесь можно добавить группы дополнительно. После изменения состава групп пользователю нужно перезайти на сайт.';
$MESS['ABCWWW_IMAGEIMPORT_JS_SESSION_EXPIRED'] = 'Сессия истекла, обновите страницу';
