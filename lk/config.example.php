<?php
// Скопируйте в config.local.php и заполните. config.local.php в Git не попадает.
return [
    // адрес сайта без косой черты в конце: из него строятся ссылки на фиды и фото
    'site_url' => '',
    // любая длинная случайная строка (не меняйте после запуска)
    'secret' => '',

    'smtp_host' => 'robots.1gb.ru',
    'smtp_port' => 25,
    'mail_from' => '',

    // сотрудники создаются при первом запуске; role: admin или agent
    'seed_users' => [
        // ['name' => 'Фамилия Имя Отчество', 'email' => '', 'phone' => '+7...', 'role' => 'admin'],
    ],

    // аварийный вход: если письмо не отправилось, код пишется в data/codes.log
    'log_codes_on_failure' => false,
    // путь к базе; можно вынести за пределы папки сайта
    'db_path' => __DIR__ . '/data/kristall.sqlite',
];
