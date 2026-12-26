<?php defined('LK_DIR') || exit;
$get = fn(string $k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$where = [];
$args = [];
if ($user['role'] !== 'admin') { $where[] = 'o.agent_id = ?'; $args[] = $user['id']; }
elseif ($get('agent') !== '') { $where[] = 'o.agent_id = ?'; $args[] = (int) $get('agent'); }
if (isset(TYPES[$get('type')])) { $where[] = 'o.type = ?'; $args[] = $get('type'); }
if (isset(STATUSES[$get('status')])) { $where[] = 'o.status = ?'; $args[] = $get('status'); }
else { $where[] = "o.status != 'archived'"; }
$rows = q('SELECT o.*, u.name AS agent_name FROM objects o JOIN users u ON u.id = o.agent_id WHERE ' . implode(' AND ', $where) . ' ORDER BY o.updated_at DESC, o.id DESC', $args)->fetchAll();
?>
<div class="head"><h1>Объекты</h1><a class="btn" href="index.php?page=object">Добавить объект</a></div>
<form class="filters" method="get" action="index.php">
    <input type="hidden" name="page" value="objects">
    <label>Тип <select name="type"><option value="">Все</option><?php foreach (TYPES as $k => $v): ?><option value="<?= $k ?>"<?= $get('type') === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach ?></select></label>
    <label>Статус <select name="status"><option value="">Все, кроме архива</option><?php foreach (STATUSES as $k => $v): ?><option value="<?= $k ?>"<?= $get('status') === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach ?></select></label>
    <?php if ($user['role'] === 'admin'): ?>
    <label>Сотрудник <select name="agent"><option value="">Все</option><?php foreach (q('SELECT id, name FROM users ORDER BY name')->fetchAll() as $u): ?><option value="<?= $u['id'] ?>"<?= $get('agent') === (string) $u['id'] ? ' selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach ?></select></label>
    <?php endif ?>
    <button class="btn btn--light">Показать</button>
</form>
<?php if (!$rows): ?><p>Объектов нет.</p><?php endif ?>
<ul class="list">
<?php foreach ($rows as $o): ?>
    <li class="card">
        <div>
            <a href="index.php?page=object&amp;id=<?= $o['id'] ?>"><b><?= e(title_of($o)) ?></b></a>
            <span class="badge badge--<?= e($o['status']) ?>"><?= e(STATUSES[$o['status']]) ?></span><br>
            <?= e(implode(', ', array_filter([$o['locality'], $o['address']]))) ?><br>
            <small><?= e(DEALS[$o['deal']]) ?> · <?= $o['price'] ? e(number_format((float) $o['price'], 0, '', ' ')) . ' ₽' : 'цена не указана' ?> · <?= e($o['agent_name']) ?></small>
        </div>
        <form method="post" action="api/objects.php">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>">
            <?php if ($o['status'] === 'archived'): ?><button class="link" name="action" value="restore">Восстановить</button>
            <?php else: ?><button class="link" name="action" value="archive" data-confirm="Убрать объект в архив? Он исчезнет с сайта и из фида.">В архив</button><?php endif ?>
        </form>
    </li>
<?php endforeach ?>
</ul>
