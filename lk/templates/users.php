<?php defined('LK_DIR') || exit;
$list = q('SELECT * FROM users ORDER BY is_active DESC, name')->fetchAll();
$list[] = ['id' => 0, 'code' => '', 'name' => '', 'email' => '', 'phone' => '', 'role' => 'agent', 'is_active' => 1, 'telegram_chat_id' => null];
?>
<h1>Сотрудники</h1>
<?php foreach ($list as $u): ?>
<form class="card grid" method="post" action="api/users.php">
    <h2><?= $u['id'] ? e($u['name']) : 'Новый сотрудник' ?></h2>
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>">
    <label>ФИО <input name="name" value="<?= e($u['name']) ?>" required></label>
    <label>E-mail для входа <input type="email" name="email" value="<?= e($u['email']) ?>" required></label>
    <label>Телефон <input type="tel" name="phone" value="<?= e($u['phone']) ?>"></label>
    <label>Код для имени фида <input name="code" value="<?= e($u['code']) ?>" pattern="[a-z0-9\-]{2,16}" placeholder="svy"></label>
    <label>Роль <select name="role"><option value="agent">Агент</option><option value="admin"<?= $u['role'] === 'admin' ? ' selected' : '' ?>>Администратор</option></select></label>
    <label class="check"><input type="checkbox" name="is_active" value="1"<?= $u['is_active'] ? ' checked' : '' ?>> Может входить</label>
    <p><small>Telegram: <?= $u['telegram_chat_id'] ? 'привязан' : 'не привязан' ?></small></p>
    <button class="btn" name="action" value="save"><?= $u['id'] ? 'Сохранить' : 'Добавить' ?></button>
</form>
<?php endforeach ?>
