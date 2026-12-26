<?php
declare(strict_types=1);
require __DIR__ . '/lib/app.php';

$user = current_user();
if (!$user) {
    render('login', ['step' => 'email', 'email' => '', 'error' => '']);
    exit;
}
$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'objects';

switch ($page) {
    case 'object':
        $id = (int) ($_GET['id'] ?? 0);
        $object = $id ? find_object($id, $user) : ['id' => 0, 'type' => 'flat', 'deal' => 'sale', 'status' => 'draft', 'agent_id' => $user['id'],
            'data_json' => '{"platforms":["yandex"]}', 'export_yandex' => 1];
        render('object', ['object' => $object, 'errors' => [], 'page' => 'objects']);
        break;
    case 'export':
        render('export');
        break;
    case 'users':
    case 'check':
        if (!is_admin()) deny();
        render($page);
        break;
    case 'profile':
        render('profile', ['bindCode' => '']);
        break;
    case 'soon':
        render('soon');
        break;
    default:
        render('objects', ['page' => 'objects']);
}
