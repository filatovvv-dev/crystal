<?php
declare(strict_types=1);
require __DIR__ . '/../lib/app.php';

$user = require_post_user();
$action = post('action');
$id = (int) post('id');
$object = $id ? find_object($id, $user) : null;
$feedNote = fn(bool $ok) => $ok ? '' : ' Но фид обновить не удалось: откройте раздел «Проверка».';

if ($action === 'archive' || $action === 'restore') {
    if (!$object) deny('Объект не найден.');
    // восстановленный объект возвращается черновиком: публикацию подтверждают отдельно
    q('UPDATE objects SET status = ?, updated_at = ? WHERE id = ?', [$action === 'archive' ? 'archived' : 'draft', date('c'), $id]);
    $ok = rebuild_user_feeds((int) $object['agent_id']);
    flash(($action === 'archive' ? 'Объект перенесён в архив.' : 'Объект восстановлен как черновик.') . $feedNote($ok));
    redirect('../index.php?page=objects');
}
if ($action !== 'save') deny('Неизвестное действие.');

[$fields, $errors] = object_from_post($user);
if ($errors) {
    render('object', ['object' => $fields + ['id' => $id, 'external_id' => $object['external_id'] ?? null], 'errors' => $errors, 'page' => 'objects'], '../');
    exit;
}

$fields['updated_at'] = date('c');
if ($object) {
    // то, чего нет в форме, при сохранении не теряется
    $keep = array_intersect_key(extra($object), ['yandex_extra' => 1, 'yandex_extra_type' => 1]);
    $fields['data_json'] = json_encode(json_decode($fields['data_json'], true) + $keep, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
if ($object) {
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($fields)));
    q("UPDATE objects SET $set WHERE id = ?", [...array_values($fields), $id]);
} else {
    $fields['created_at'] = $fields['updated_at'];
    q('INSERT INTO objects (' . implode(', ', array_keys($fields)) . ') VALUES (' . implode(', ', array_fill(0, count($fields), '?')) . ')', array_values($fields));
    $id = (int) db()->lastInsertId();
}
update_photos($id, array_map('strval', (array) ($_POST['delete_photos'] ?? [])), (int) post('main_photo'));
$photoErrors = add_photos($id, $_FILES['photos'] ?? []);

$ok = rebuild_user_feeds((int) $fields['agent_id'], (int) ($object['agent_id'] ?? $fields['agent_id']));
$message = 'Сохранено.' . $feedNote($ok);
if ($photoErrors) $message .= ' ' . implode(' ', $photoErrors);
if ($fields['status'] === 'active' && !catalog_of($fields)) $message .= ' Для такой сделки на сайте нет раздела: объект будет только в фиде.';
flash($message);
redirect("../index.php?page=object&id=$id");
