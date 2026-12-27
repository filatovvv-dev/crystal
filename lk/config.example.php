<?php
// Скопируйте в config.local.php и заполните. config.local.php в Git не попадает.
return [
    // адрес сайта без косой черты в конце: из него строятся ссылки на фиды и фото
    'site_url' => '',
    // любая длинная случайная строка (не меняйте после запуска)
    'secret' => '',

    'telegram_enabled' => false,                     // true — слать коды в Telegram (с 1gb.ru он недоступен)
    'telegram_token' => '',
    'telegram_bot_name' => '',                       // имя бота без @
    'telegram_api_base' => 'https://api.telegram.org',

    'smtp_host' => 'robots.1gb.ru',
    'smtp_port' => 25,
    'mail_from' => '',

    // сотрудники создаются при первом запуске; role: admin или agent
    'seed_users' => [
        // ['name' => 'Фамилия Имя Отчество', 'email' => '', 'phone' => '+7...', 'role' => 'admin'],
    ],

    // аварийный вход: если письмо и Telegram не отправились, код пишется в data/codes.log
    'log_codes_on_failure' => false,
    // путь к базе; можно вынести за пределы папки сайта
    'db_path' => __DIR__ . '/data/kristall.sqlite',
];
