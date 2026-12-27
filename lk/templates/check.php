<?php defined('LK_DIR') || exit;
$checks = [];
foreach (['pdo_sqlite', 'curl', 'gd', 'openssl'] as $ext) $checks["Расширение PHP $ext"] = extension_loaded($ext);
$checks['GD умеет WebP'] = function_exists('imagewebp');
$checks['Запись в lk/data'] = is_writable(LK_DIR . '/data');
$checks['Запись в lk/feeds'] = is_writable(LK_DIR . '/feeds');
$checks['site_url совпадает с адресом, по которому открыт кабинет'] = strcasecmp((string) parse_url(site_url(), PHP_URL_HOST), explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]) === 0;
$checks['Соединение защищено (HTTPS)'] = is_https();
$telegram = (string) config('telegram_token') === '' ? 'Telegram не настроен — используется Email'
    : (telegram('getMe') === null ? 'Telegram недоступен (таймаут или ошибка) — используется Email'
        : (telegram_enabled() ? 'Telegram доступен и включён, запасной канал — Email' : 'Telegram доступен, но выключен (telegram_enabled) — используется Email'));

// база не должна скачиваться из интернета
$db = realpath((string) config('db_path', LK_DIR . '/data/kristall.sqlite'));
$lk = realpath(LK_DIR);
$exposed = null;
if ($db && $lk && !str_starts_with($db, $lk . DIRECTORY_SEPARATOR)) {
    $exposed = false;
} elseif ($db && site_url() !== '') {
    $curl = curl_init(site_url() . '/lk/' . str_replace('\\', '/', substr($db, strlen($lk) + 1)));
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_RANGE => '0-15', CURLOPT_FOLLOWLOCATION => true]);
    $body = curl_exec($curl);
    if (curl_getinfo($curl, CURLINFO_HTTP_CODE)) $exposed = str_starts_with((string) $body, 'SQLite format');
}
?>
<h1>Проверка сервера</h1>
<?php if ($exposed): ?><p class="errors" role="alert"><b>База данных скачивается из интернета.</b> Перенесите её за пределы папки сайта (параметр db_path в config.local.php) или закройте папку lk/data в настройках хостинга.</p><?php endif ?>
<ul class="card">
<?php foreach ($checks as $label => $ok): ?><li><?= $ok ? '✅' : '❌' ?> <?= e($label) ?></li><?php endforeach ?>
    <li>ℹ️ <?= e($telegram) ?></li>
    <li><?= $exposed === false ? '✅ База закрыта от скачивания' : ($exposed ? '❌ База открыта' : '⚠️ Не удалось проверить, закрыта ли база: откройте адрес /lk/data/kristall.sqlite в браузере, должна быть ошибка') ?></li>
    <li>PHP <?= e(PHP_VERSION) ?>, загрузка файла до <?= e(ini_get('upload_max_filesize')) ?>, всего за раз до <?= e(ini_get('post_max_size')) ?></li>
</ul>
<h2>Объекты сайта</h2>
<section class="card">
    <p>Объектов в кабинете: <b><?= (int) q('SELECT COUNT(*) FROM objects')->fetchColumn() ?></b>, из них перенесено из фидов: <b><?= (int) q('SELECT COUNT(*) FROM objects WHERE external_id IS NOT NULL')->fetchColumn() ?></b>.
    <?= setting('migrated') === '1' ? 'Перенос выполнен: каталоги сайта читают только данные кабинета.' : 'Перенос не завершён: каталоги сайта пока показывают и прежние объекты.' ?></p>
    <form method="post" action="api/users.php"><?= csrf_field() ?><button class="btn" name="action" value="migrate">Перенести объекты сайта в кабинет</button></form>
    <p><small>Повторный запуск не создаёт дублей и не меняет уже перенесённые объекты.</small></p>
</section>
<?php $flags = cookie_options(0); $savePath = (string) session_save_path(); $dir = preg_replace('~^.*;~', '', $savePath) ?: sys_get_temp_dir(); ?>
<h2>Адрес и вход</h2>
<ul class="card">
    <li>site_url: <b><?= e(site_url() ?: 'не задан') ?></b></li>
    <li>Этот запрос определён как <b><?= is_https() ? 'HTTPS' : 'HTTP (без шифрования)' ?></b></li>
    <li>Cookie входа <b><?= e(COOKIE) ?></b>: <?= isset($_COOKIE[COOKIE]) ? 'получена от браузера' : 'не получена' ?>; выставляется с флагами path=<?= e($flags['path']) ?>, Secure=<?= $flags['secure'] ? 'да' : 'нет' ?>, HttpOnly, SameSite=<?= e($flags['samesite']) ?></li>
    <li>Сессии кабинета хранятся в базе SQLite; PHP-сессии и PHPSESSID не используются</li>
    <li>session.save_path (для справки): <?= e($savePath ?: 'не задан, используется ' . $dir) ?> — <?= @is_writable($dir) ? 'запись есть' : 'записи нет' ?></li>
</ul>
<form method="post" action="api/users.php"><?= csrf_field() ?><button class="btn" name="action" value="test_mail">Отправить мне проверочное письмо</button></form>
