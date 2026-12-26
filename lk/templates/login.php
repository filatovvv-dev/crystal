<?php defined('LK_DIR') || exit; ?>
<section class="card narrow">
    <h1>Вход в кабинет</h1>
    <?php if ($error): ?><p class="errors" role="alert"><?= e($error) ?></p><?php endif ?>
    <?php if ($step === 'email'): ?>
    <form method="post" action="<?= $base ?>api/auth.php">
        <label>E-mail сотрудника <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="username"></label>
        <button class="btn" name="action" value="request">Получить код</button>
    </form>
    <?php else: ?>
    <p>Если адрес есть в списке сотрудников, код отправлен в Telegram или на почту. Он действует 10 минут.</p>
    <form method="post" action="<?= $base ?>api/auth.php">
        <input type="hidden" name="email" value="<?= e($email) ?>">
        <label>Код из сообщения <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus></label>
        <button class="btn" name="action" value="verify">Войти</button>
    </form>
    <p><a href="<?= $base ?>index.php">Другой адрес или новый код</a></p>
    <?php endif ?>
</section>
