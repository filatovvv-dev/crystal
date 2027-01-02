<?php
/* Заявки с форм сайта: письмо на почту агентства, в базу не сохраняются.
   SMTP берётся из lk/config.local.php, отправка — lk/lib/mailer.php. */
declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('Europe/Moscow');

const LEAD_TO = 'mail@kristall-karelia.ru';
const MIN_FILL_MS = 3000;
const PER_IP_HOUR = 5;
const TOTAL_HOUR = 60;
const DATA_DIR = __DIR__ . '/../lk/data';
// что можно выбрать в списке каждого вида формы и как это назвать в письме
const KINDS = [
    'sale' => ['Что планирует продать', ['Квартира', 'Дом', 'Участок', 'Гараж или паркинг', 'Коммерческая недвижимость', 'Другое']],
    'ipoteka' => ['Интересует', ['Обычная ипотека', 'Военная ипотека', 'Материнский капитал', 'Другое']],
    'strahovanie' => ['Интересует', ['Ипотечное страхование', 'ОСАГО', 'КАСКО', 'Недвижимость и имущество', 'Другое']],
];

// mailer.php обращается к этим двум функциям; личный кабинет целиком не подключается
function config(string $key, mixed $default = ''): mixed
{
    static $config = null;
    if ($config === null) {
        $file = __DIR__ . '/../lk/config.local.php';
        $config = is_file($file) ? (array) require $file : [];
    }
    $value = $config[$key] ?? null;
    if ($value === null || $value === '') $value = $key === 'mail_from' ? 'crystalbot@kristall-karelia.ru' : $default;
    return $value;
}

function log_error(string $message): void
{
    @file_put_contents(DATA_DIR . '/error.log', date('c') . ' ' . str_replace(["\r", "\n"], ' ', $message) . "\n", FILE_APPEND);
}

require __DIR__ . '/../lk/lib/mailer.php';

/** JSON для скрипта сайта, простая страница — если JavaScript выключен */
function answer(int $status, string $message): never
{
    $ok = $status === 200;
    http_response_code($status);
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($ok ? ['ok' => true] : ['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    $title = $ok ? 'Заявка отправлена' : 'Заявка не отправлена';
    $text = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>$title — «Кристалл»</title><link rel="stylesheet" href="../css/fonts.css?v=1"><link rel="stylesheet" href="../css/style.css?v=12"></head>
<body><main><section><div class="container prose"><h1>$title</h1><p>$text</p>
<p>Телефон: <a href="tel:+78142555000">+7&nbsp;8142&nbsp;555-000</a>, e-mail: <a href="mailto:mail@kristall-karelia.ru">mail@kristall-karelia.ru</a></p>
<p><a href="../">На главную</a> (чтобы вернуться к заполненной форме, нажмите «Назад»)</p></div></section></main></body>
</html>
HTML;
    exit;
}

/** Поле формы: только корректный UTF-8, без управляющих символов, не длиннее $max */
function field(array $input, string $name, int $max, bool $multiline = false): string
{
    $value = $input[$name] ?? '';
    if (!is_string($value) || !preg_match('//u', $value)) return '';
    $value = str_replace("\r\n", "\n", $value);
    $value = trim((string) preg_replace($multiline ? '~[^\P{Cc}\n\t]~u' : '~\p{Cc}+~u', ' ', $value));
    preg_match('~^.{0,' . $max . '}~us', $value, $m);
    return $m[0] ?? '';
}

function length(string $value): int
{
    return (int) preg_match_all('~.~us', $value);
}

function contact_valid(string $value): bool
{
    if (str_starts_with($value, '@')) return (bool) preg_match('~^@\w{5,32}$~', $value);
    if (str_contains($value, '@')) return (bool) preg_match('~^\S+@\S+\.\S+$~u', $value);
    return preg_match('~^[\d\s()+-]+$~', $value) && strlen((string) preg_replace('~\D~', '', $value)) >= 10;
}

/** За прокси хостинга REMOTE_ADDR у всех одинаковый (внутренний) — тогда берём адрес, добавленный прокси */
function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return $ip;
    $parts = explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    $forwarded = trim((string) end($parts));
    return filter_var($forwarded, FILTER_VALIDATE_IP) ? $forwarded : $ip;
}

/** Не больше PER_IP_HOUR заявок с адреса и TOTAL_HOUR всего за час. Хранится только хэш адреса. */
function within_limits(string $ip): bool
{
    $file = @fopen(DATA_DIR . '/lead-limits.json', 'c+');
    if (!$file || !flock($file, LOCK_EX)) {
        log_error('Заявки: не удалось открыть файл лимитов');
        return true; // из-за ошибки на диске заявку не теряем
    }
    $since = time() - 3600;
    $hits = array_values(array_filter((array) json_decode((string) stream_get_contents($file), true),
        fn($hit) => is_array($hit) && ($hit[0] ?? 0) > $since));
    $key = substr(hash_hmac('sha256', $ip, (string) config('secret', 'lead')), 0, 16);
    $allowed = count($hits) < TOTAL_HOUR && count(array_filter($hits, fn($hit) => $hit[1] === $key)) < PER_IP_HOUR;
    if ($allowed) $hits[] = [time(), $key];
    ftruncate($file, 0);
    rewind($file);
    fwrite($file, (string) json_encode($hits));
    fclose($file);
    return $allowed;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    answer(405, 'Заявка отправляется из формы на сайте.');
}
$input = $_POST;
if (str_starts_with((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
    $input = (array) json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
}

// антиспам: скрытое поле и слишком быстрое заполнение (время присылает скрипт сайта)
if (($input['hp_field'] ?? '') !== '') answer(422, 'Заявка не принята. Позвоните нам или напишите на почту.');
$elapsed = field($input, 'elapsed', 12);
if ($elapsed !== '' && (int) $elapsed < MIN_FILL_MS) answer(422, 'Форма заполнена слишком быстро. Подождите пару секунд и нажмите кнопку ещё раз.');

$name = field($input, 'name', 100);
$contact = field($input, 'contact', 100);
if (length($name) < 2) answer(422, 'Укажите имя: не менее двух букв.');
if (!contact_valid($contact)) answer(422, 'Укажите телефон, e-mail или @ник в Telegram.');
if (($input['agree'] ?? '') !== '1') answer(422, 'Отметьте согласие: без него мы не можем принять заявку.');

$kind = field($input, 'kind', 20);
if (!isset(KINDS[$kind])) $kind = 'sale';
[$label, $options] = KINDS[$kind];
$type = field($input, 'type', 60);
if ($type !== '' && !in_array($type, $options, true)) answer(422, 'Выберите значение из списка.');
$message = field($input, 'message', 2001, true);
if (length($message) > 2000) answer(422, 'Комментарий слишком длинный: не больше 2000 знаков.');

$ip = client_ip();
if (!within_limits($ip)) answer(429, 'Слишком много заявок подряд. Попробуйте через час или позвоните нам.');

$site = rtrim((string) config('site_url'), '/');
$text = implode("\n", [
    "Имя: $name",
    "Связаться: $contact",
    'Тема: ' . (field($input, 'topic', 150) ?: 'Консультация'),
    "$label: " . ($type ?: 'не указано'),
    'Комментарий: ' . ($message !== '' ? $message : '—'),
    '',
    'Дата и время: ' . date('d.m.Y H:i') . ' (МСК)',
    'Согласие на обработку персональных данных по Политике дано' . ($site !== '' ? " ($site/privacy.html)." : '.'),
    "IP: $ip",
]);
if (!send_mail(LEAD_TO, 'Заявка с сайта: ' . ($type ?: 'консультация'), $text)) {
    answer(502, 'Не удалось отправить заявку. Позвоните нам или напишите на почту.');
}
answer(200, 'Спасибо, заявка отправлена. Мы свяжемся с вами.');
