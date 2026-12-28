<?php
declare(strict_types=1);
require __DIR__ . '/../lib/app.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') redirect('../index.php');
$action = post('action');
$email = strtolower(post('email', 100));

if ($action === 'request') {
    $error = filter_var($email, FILTER_VALIDATE_EMAIL) ? request_login_code($email) : 'Введите e-mail.';
    render('login', ['email' => $email, 'step' => $error === '' ? 'code' : 'email', 'error' => $error], '../');
    exit;
}
if ($action === 'verify') {
    if (verify_login_code($email, preg_replace('~\D~', '', post('code', 20)))) redirect('../index.php');
    render('login', ['email' => $email, 'step' => 'code', 'error' => 'Код не подошёл или устарел. После пяти неверных попыток запросите новый.'], '../');
    exit;
}

$user = require_post_user();
switch ($action) {
    case 'logout':
        logout();
        redirect('../index.php');
}
redirect('../index.php?page=profile');
