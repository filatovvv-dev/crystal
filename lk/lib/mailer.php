<?php
declare(strict_types=1);

/** Отправка письма по SMTP без авторизации (релей хостинга) */
function send_mail(string $to, string $subject, string $text): bool
{
    $from = (string) config('mail_from');
    if (!filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        log_error('SMTP: не задан mail_from или неверный адрес получателя');
        return false;
    }
    $socket = @stream_socket_client('tcp://' . config('smtp_host', 'robots.1gb.ru') . ':' . (int) config('smtp_port', 25), $errno, $error, 8);
    if (!$socket) {
        log_error("SMTP: нет соединения: $error");
        return false;
    }
    stream_set_timeout($socket, 8);

    $talk = function (?string $command, string $expect) use ($socket): bool {
        if ($command !== null) fwrite($socket, $command . "\r\n");
        do {
            $line = fgets($socket, 1024);
            if ($line === false) return false;
        } while (isset($line[3]) && $line[3] === '-');
        if (!str_starts_with($line, $expect)) {
            log_error('SMTP: ' . trim($line));
            return false;
        }
        return true;
    };

    $host = parse_url((string) config('site_url'), PHP_URL_HOST) ?: 'localhost';
    $message = implode("\r\n", [
        'Date: ' . date('r'),
        "From: <$from>",
        "To: <$to>",
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Message-ID: <' . bin2hex(random_bytes(12)) . "@$host>",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=utf-8',
        'Content-Transfer-Encoding: base64',
        '',
        rtrim(chunk_split(base64_encode($text))),
    ]);
    $ok = $talk(null, '220') && $talk("EHLO $host", '250') && $talk("MAIL FROM:<$from>", '250')
        && $talk("RCPT TO:<$to>", '25') && $talk('DATA', '354') && $talk($message . "\r\n.", '250');
    fwrite($socket, "QUIT\r\n");
    fclose($socket);
    return $ok;
}
