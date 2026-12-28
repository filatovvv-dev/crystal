<?php
declare(strict_types=1);
require __DIR__ . '/../lib/app.php';

$user = require_post_user();
$action = post('action');

// свою ссылку на фид может пересобрать и сменить любой сотрудник, чужую — только админ
$id = (int) post('id');
if ($action === 'rebuild' || $action === 'new_token') {
    if (!is_admin() && $id !== (int) $user['id']) deny();
    $target = q('SELECT * FROM users WHERE id = ?', [$id])->fetch() ?: deny('Сотрудник не найден.');
    if ($action === 'new_token') {
        $dir = SITE_DIR . "/feeds/{$target['feed_token']}";
        drop_feeds($target['feed_token']);
        @unlink("$dir/index.html");
        @rmdir($dir);
        q('UPDATE users SET feed_token = ? WHERE id = ?', [bin2hex(random_bytes(16)), $id]);
    }
    flash(rebuild_user_feeds($id) ? 'Фид обновлён.' : 'Фид обновить не удалось: откройте раздел «Проверка».');
    redirect('../index.php?page=export');
}

if (!is_admin()) deny();

if ($action === 'test_mail') {
    flash(send_mail($user['email'], 'Проверка почты личного кабинета', 'Письмо доставлено: отправка кодов по почте работает.')
        ? "Письмо принято почтовым сервером. Проверьте ящик {$user['email']} и папку «Спам»."
        : 'Письмо не отправилось. Подробности — в файле lk/data/error.log.');
    redirect('../index.php?page=check');
}
if ($action === 'migrate') {
    require __DIR__ . '/../lib/migration.php';
    flash(run_migration());
    redirect('../index.php?page=check');
}
if ($action !== 'save') deny('Неизвестное действие.');

$name = post('name', 100);
$email = strtolower(post('email', 100));
$phone = post('phone', 30);
$role = post('role') === 'admin' ? 'admin' : 'agent';
$active = post('is_active') === '1' ? 1 : 0;
$code = strtolower(post('code', 16));

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    flash('Нужны имя и правильный e-mail.');
} elseif (q('SELECT 1 FROM users WHERE email = ? AND id != ?', [$email, $id])->fetchColumn()) {
    flash('Сотрудник с таким e-mail уже есть.');
} elseif ($code !== '' && !preg_match('~^[a-z0-9-]{2,16}$~', $code)) {
    flash('Код сотрудника: 2–16 латинских букв, цифр или дефисов.');
} elseif ($code !== '' && q('SELECT 1 FROM users WHERE code = ? AND id != ?', [$code, $id])->fetchColumn()) {
    flash('Такой код уже занят.');
} elseif ($id === (int) $user['id'] && (!$active || $role !== 'admin')) {
    flash('Нельзя отключить себя или снять с себя права администратора.');
} else {
    if ($id) {
        q('UPDATE users SET name = ?, email = ?, phone = ?, role = ?, is_active = ? WHERE id = ?', [$name, $email, $phone, $role, $active, $id]);
        if (!$active) q('DELETE FROM sessions WHERE user_id = ?', [$id]);
    } else {
        q('INSERT INTO users (name, email, phone, role, is_active, feed_token) VALUES (?, ?, ?, ?, ?, ?)', [$name, $email, $phone, $role, $active, bin2hex(random_bytes(16))]);
        $id = (int) db()->lastInsertId();
    }
    q('UPDATE users SET code = ? WHERE id = ?', [$code !== '' ? $code : free_code($id), $id]);
    flash(rebuild_user_feeds($id) ? 'Сотрудник сохранён.' : 'Сотрудник сохранён, но фид обновить не удалось.');
}
redirect('../index.php?page=users');
