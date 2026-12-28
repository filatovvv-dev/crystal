<?php
declare(strict_types=1);

ini_set('display_errors', '0');
const LK_DIR = __DIR__ . '/..';
/** Корень сайта: фиды и фото лежат в SITE_DIR/feeds, пути в базе вида feeds/photos/... */
const SITE_DIR = LK_DIR . '/..';

require __DIR__ . '/db.php';
require __DIR__ . '/phones.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/objects.php';
require __DIR__ . '/feeds.php';

function config(string $key, mixed $default = ''): mixed
{
    static $config = null;
    if ($config === null) {
        $file = LK_DIR . '/config.local.php';
        if (!is_file($file)) {
            http_response_code(503);
            exit('Личный кабинет не настроен: нет файла lk/config.local.php (см. lk/config.example.php).');
        }
        $config = require $file;
        if (strlen((string) ($config['secret'] ?? '')) < 16) {
            http_response_code(503);
            exit('Личный кабинет не настроен: задайте в config.local.php строку secret не короче 16 символов.');
        }
    }
    $value = $config[$key] ?? null;
    return $value === null || $value === '' ? $default : $value;
}

function log_error(string $message): void
{
    @file_put_contents(LK_DIR . '/data/error.log', date('c') . ' ' . str_replace(["\r", "\n"], ' ', $message) . "\n", FILE_APPEND);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Обрезает строку по символам без расширения mbstring */
function cut(string $value, int $max): string
{
    return preg_match('~^.{0,' . $max . '}~us', $value, $m) ? $m[0] : '';
}

function post(string $key, int $max = 200): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? cut(trim($value), $max) : '';
}

function send_headers(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
}

/** $base — путь от текущего скрипта до папки lk/ ('' или '../') */
function render(string $template, array $vars = [], string $base = ''): void
{
    send_headers();
    $vars += ['user' => current_user(), 'base' => $base, 'page' => $template, 'title' => 'Личный кабинет'];
    extract($vars);
    ob_start();
    require LK_DIR . "/templates/$template.php";
    $content = ob_get_clean();
    require LK_DIR . '/templates/layout.php';
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function deny(string $message = 'Недостаточно прав.'): never
{
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

upgrade_feeds();
