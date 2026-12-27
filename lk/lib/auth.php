<?php
declare(strict_types=1);

const SESSION_DAYS = 14;
const COOKIE = 'lk_session';

function code_hash(string $code): string
{
    return hash_hmac('sha256', $code, (string) config('secret'));
}

/** HTTPS определяется по самому запросу, а не по site_url */
function is_https(): bool
{
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    $forwarded = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    return ($https !== '' && $https !== 'off') || $forwarded === 'https' || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

function cookie_options(int $expires): array
{
    return ['expires' => $expires, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax'];
}

/** Всегда отвечает одинаково, чтобы нельзя было проверить, есть ли такой адрес */
function request_login_code(string $email): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!rate_limit("ip:$ip", 10, 3600)) return 'Слишком много запросов. Повторите позже.';
    if (!rate_limit('mail1:' . code_hash($email), 1, 60)) return 'Код уже запрошен. Новый можно получить через минуту.';
    if (!rate_limit('mailh:' . code_hash($email), 5, 3600) || !rate_limit('maild:' . code_hash($email), 15, 86400)) {
        return 'Слишком много запросов. Повторите позже.';
    }
    $user = q('SELECT * FROM users WHERE email = ? AND is_active = 1', [$email])->fetch();
    if ($user) {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $text = "Код для входа в личный кабинет «Кристалла»: $code\nДействует 10 минут. Если вы не запрашивали код, ничего не делайте.";
        $channel = 'telegram';
        $sent = telegram_enabled() && $user['telegram_chat_id'] && telegram('sendMessage', ['chat_id' => $user['telegram_chat_id'], 'text' => $text]);
        if (!$sent) {
            $channel = 'email';
            $sent = send_mail($user['email'], 'Код для входа в личный кабинет', $text);
        }
        if (!$sent && config('log_codes_on_failure', false)) {
            @file_put_contents(LK_DIR . '/data/codes.log', date('c') . " {$user['email']} $code\n", FILE_APPEND);
            $sent = true;
        }
        q("UPDATE login_codes SET used = 1 WHERE user_id = ? AND channel != 'bind'", [$user['id']]);
        if ($sent) {
            q('INSERT INTO login_codes (user_id, code, channel, expires_at) VALUES (?, ?, ?, ?)', [$user['id'], code_hash($code), $channel, time() + 600]);
        }
    }
    return '';
}

function verify_login_code(string $email, string $code): bool
{
    if (!rate_limit('verify:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30, 3600)) return false;
    $row = q("SELECT c.* FROM login_codes c JOIN users u ON u.id = c.user_id
        WHERE u.email = ? AND u.is_active = 1 AND c.channel != 'bind' AND c.used = 0 AND c.expires_at > ?
        ORDER BY c.id DESC LIMIT 1", [$email, time()])->fetch();
    if (!$row) return false;
    // попытка засчитывается до проверки, чтобы параллельные запросы не обошли лимит
    if (q('UPDATE login_codes SET attempts = attempts + 1 WHERE id = ? AND attempts < 5 AND used = 0', [$row['id']])->rowCount() !== 1) return false;
    if (!hash_equals($row['code'], code_hash($code))) return false;
    if (q('UPDATE login_codes SET used = 1 WHERE id = ? AND used = 0', [$row['id']])->rowCount() !== 1) return false;

    $token = bin2hex(random_bytes(32));
    $expires = time() + SESSION_DAYS * 86400;
    q('DELETE FROM sessions WHERE expires_at < ?', [time()]);
    q('INSERT INTO sessions (token, user_id, expires_at) VALUES (?, ?, ?)', [hash('sha256', $token), $row['user_id'], $expires]);
    setcookie(COOKIE, $token, cookie_options($expires));
    return true;
}

function session_key(): string
{
    $token = $_COOKIE[COOKIE] ?? '';
    return is_string($token) && $token !== '' ? hash('sha256', $token) : '';
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = session_key() === '' ? null : (q('SELECT u.* FROM sessions s JOIN users u ON u.id = s.user_id
            WHERE s.token = ? AND s.expires_at > ? AND u.is_active = 1', [session_key(), time()])->fetch() ?: null);
    }
    return $user;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function csrf_token(): string
{
    return hash_hmac('sha256', 'csrf:' . session_key(), (string) config('secret'));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Для обработчиков изменений: POST, вход выполнен, токен формы верный */
function require_post_user(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') deny('Только POST.');
    $user = current_user() ?? redirect('../index.php');
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) deny('Файлы слишком большие для сервера. Загрузите меньше фотографий за один раз.');
    if (!hash_equals(csrf_token(), post('csrf', 100))) deny('Форма устарела. Обновите страницу и повторите.');
    return $user;
}

function flash(string $message): void
{
    q('UPDATE sessions SET flash = ? WHERE token = ?', [$message, session_key()]);
}

function take_flash(): string
{
    if (session_key() === '') return '';
    $message = (string) q('SELECT flash FROM sessions WHERE token = ?', [session_key()])->fetchColumn();
    if ($message !== '') q('UPDATE sessions SET flash = NULL WHERE token = ?', [session_key()]);
    return $message;
}

function logout(): void
{
    q('DELETE FROM sessions WHERE token = ?', [session_key()]);
    setcookie(COOKIE, '', cookie_options(1));
}
