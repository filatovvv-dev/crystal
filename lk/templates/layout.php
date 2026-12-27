<?php defined('LK_DIR') || exit;
// чтобы добавить раздел: строка здесь, шаблон в templates/ и case в index.php
$menu = [
    'objects' => ['Объекты', false], 'export' => ['Выгрузка', false], 'users' => ['Сотрудники', true], 'check' => ['Проверка', true],
    'soon&s=leads' => ['Заявки', false], 'soon&s=clients' => ['Клиенты', false], 'soon&s=reports' => ['Отчёты', false], 'profile' => ['Профиль', false],
];
$notice = $user ? take_flash() : '';
?><!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> — «Кристалл»</title>
    <link rel="icon" type="image/svg+xml" href="<?= $base ?>../images/favicon.svg">
    <link rel="stylesheet" href="<?= $base ?>../css/fonts.css">
    <link rel="stylesheet" href="<?= $base ?>assets/lk.css?v=2">
</head>
<body>
<header class="top">
    <a href="<?= $base ?>index.php"><img src="<?= $base ?>../images/crystal2026.svg" width="110" height="48" alt="Кристалл"></a>
    <?php if ($user): ?>
    <nav aria-label="Разделы кабинета">
        <?php foreach ($menu as $key => [$label, $adminOnly]): if ($adminOnly && $user['role'] !== 'admin') continue; $soon = str_starts_with($key, 'soon'); ?>
        <a href="<?= $base ?>index.php?page=<?= e($key) ?>" class="<?= $soon ? 'soon' : '' ?>"<?= $page === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach ?>
    </nav>
    <form method="post" action="<?= $base ?>api/auth.php"><?= csrf_field() ?><button name="action" value="logout" class="link">Выйти</button></form>
    <?php endif ?>
</header>
<main>
    <?php if ($notice): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif ?>
    <?= $content ?>
</main>
<script src="<?= $base ?>assets/lk.js?v=3"></script>
</body>
</html>
