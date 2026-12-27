<?php
declare(strict_types=1);

/** Telegram как канал входа выключен, пока это явно не разрешено в config.local.php */
function telegram_enabled(): bool
{
    return (bool) config('telegram_enabled', false) && (string) config('telegram_token') !== '';
}

/** Вызов Bot API; null — недоступен или вернул ошибку */
function telegram(string $method, array $params = []): ?array
{
    $token = (string) config('telegram_token');
    if ($token === '') return null;
    $curl = curl_init(rtrim((string) config('telegram_api_base', 'https://api.telegram.org'), '/') . "/bot$token/$method");
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 4,
    ]);
    $body = curl_exec($curl);
    $data = is_string($body) ? json_decode($body, true) : null;
    if (empty($data['ok'])) {
        // адрес запроса содержит токен, поэтому в журнал его не пишем
        log_error("Telegram $method: " . ($data['description'] ?? curl_error($curl)));
        return null;
    }
    return $data;
}

/** Читает новые сообщения боту и выполняет /bind КОД. false — Telegram недоступен */
function telegram_process_updates(): bool
{
    $offset = (int) q("SELECT value FROM settings WHERE name = 'tg_offset'")->fetchColumn();
    $data = telegram('getUpdates', ['offset' => $offset, 'timeout' => 0]);
    if ($data === null) return false;

    foreach ($data['result'] as $update) {
        $offset = max($offset, $update['update_id'] + 1);
        $message = $update['message'] ?? null;
        if (!$message || ($message['chat']['type'] ?? '') !== 'private') continue;
        if (!preg_match('~^/bind(?:@\w+)?\s+([A-Z0-9]{8})$~i', trim($message['text'] ?? ''), $m)) continue;
        $row = q("SELECT id, user_id FROM login_codes WHERE channel = 'bind' AND used = 0 AND expires_at > ? AND code = ?",
            [time(), code_hash(strtoupper($m[1]))])->fetch();
        if (!$row) continue;
        $chat = (string) $message['chat']['id'];
        q('UPDATE login_codes SET used = 1 WHERE id = ?', [$row['id']]);
        q('UPDATE users SET telegram_chat_id = NULL WHERE telegram_chat_id = ?', [$chat]);
        q('UPDATE users SET telegram_chat_id = ? WHERE id = ?', [$chat, $row['user_id']]);
        telegram('sendMessage', ['chat_id' => $chat, 'text' => 'Telegram привязан. Коды для входа в личный кабинет «Кристалла» будут приходить сюда.']);
    }
    q("INSERT INTO settings (name, value) VALUES ('tg_offset', ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value", [$offset]);
    return true;
}
