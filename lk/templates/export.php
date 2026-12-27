<?php defined('LK_DIR') || exit;
$users = $user['role'] === 'admin' ? q('SELECT * FROM users WHERE is_active = 1 ORDER BY name')->fetchAll() : [$user];
?>
<h1>Выгрузка</h1>
<p>У каждого сотрудника своя ссылка на фид Яндекс Недвижимости. В фид попадают его опубликованные объекты с отметкой «Яндекс Недвижимость»; он пересобирается после каждого изменения.</p>
<p><small>Яндекс принимает фид, в котором не меньше 10 объявлений, прошедших проверку. Ссылку не публикуйте: по ней доступны все ваши объявления.</small></p>
<?php foreach ($users as $u): $count = (int) q("SELECT COUNT(*) FROM objects WHERE agent_id = ? AND status = 'active' AND export_yandex = 1", [$u['id']])->fetchColumn(); ?>
<section class="card">
    <h2><?= e($u['name']) ?></h2>
    <?php if (!is_file(feed_path($u))) rebuild_user_feeds((int) $u['id']); ?>
    <p>Объявлений в фиде: <b><?= $count ?></b> · файл <b><?= e(feed_name($u)) ?></b></p>
    <label>Ссылка на фид <input readonly value="<?= e(feed_url($u)) ?>" id="feed<?= $u['id'] ?>"></label>
    <form method="post" action="api/users.php" class="row">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>">
        <button type="button" class="btn" data-copy="feed<?= $u['id'] ?>">Скопировать</button>
        <button class="btn btn--light" name="action" value="rebuild">Пересобрать</button>
        <button class="link" name="action" value="new_token" data-confirm="Старая ссылка перестанет работать, новую нужно будет заново указать на площадке. Сменить?">Сменить ссылку</button>
    </form>
</section>
<?php endforeach ?>
