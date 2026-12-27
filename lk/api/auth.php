<?php
declare(strict_types=1);
require __DIR__ . '/../lib/app.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') redirect('../index.php');
$action = post('action');
$email = strtolower(post('email', 100));

if ($action === 'request') {
    $error = filter_var($email, FILTER_VALIDATE_EMAIL) ? request_login_code($email) : 'Введите e-mail.';
    render('login', ['email' => $email, 'step' => $error === '' ? 'code' : 'email', 'error' => $error], '../');
    exit;
}
if ($action === 'verify') {
    if (verify_login_code($email, preg_replace('~\D~', '', post('code', 20)))) redirect('../index.php');
    render('login', ['email' => $email, 'step' => 'code', 'error' => 'Код не подошёл или устарел. После пяти неверных попыток запросите новый.'], '../');
    exit;
}

$user = require_post_user();
if (str_starts_with($action, 'bind_') && !telegram_enabled()) redirect('../index.php?page=profile');
switch ($action) {
    case 'logout':
        logout();
        redirect('../index.php');
    case 'bind_start':
        $code = strtoupper(bin2hex(random_bytes(4)));
        q("UPDATE login_codes SET used = 1 WHERE user_id = ? AND channel = 'bind'", [$user['id']]);
        q("INSERT INTO login_codes (user_id, code, channel, expires_at) VALUES (?, ?, 'bind', ?)", [$user['id'], code_hash($code), time() + 600]);
        render('profile', ['bindCode' => $code, 'page' => 'profile'], '../');
        exit;
    case 'bind_check':
        if (!telegram_process_updates()) {
            flash('Сервер не смог связаться с Telegram. Коды входа будут приходить на почту.');
        } else {
            $chat = q('SELECT telegram_chat_id FROM users WHERE id = ?', [$user['id']])->fetchColumn();
            flash($chat ? 'Telegram привязан.' : 'Сообщение боту пока не получено. Отправьте команду и проверьте ещё раз.');
        }
        break;
    case 'unbind':
        q('UPDATE users SET telegram_chat_id = NULL WHERE id = ?', [$user['id']]);
        flash('Telegram отвязан.');
        break;
}
redirect('../index.php?page=profile');
