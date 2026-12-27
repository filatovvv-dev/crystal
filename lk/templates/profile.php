<?php defined('LK_DIR') || exit;
$chat = q('SELECT telegram_chat_id FROM users WHERE id = ?', [$user['id']])->fetchColumn();
$bot = (string) config('telegram_bot_name');
?>
<h1>Профиль</h1>
<section class="card narrow">
    <p><b><?= e($user['name']) ?></b><br><?= e($user['email']) ?><br><?= e($user['phone']) ?></p>
    <?php if ((string) config('telegram_token') === ''): ?>
    <p>Коды входа приходят на почту.</p>
    <?php else: ?>
    <h2>Коды входа в Telegram</h2>
    <p><?= $chat ? 'Telegram привязан: коды приходят туда.' : 'Telegram не привязан: коды приходят на почту.' ?></p>
    <?php if ($bindCode): ?>
    <p>Отправьте боту <?= $bot ? '<a href="https://t.me/' . e($bot) . '" target="_blank" rel="noopener">@' . e($bot) . '</a>' : '' ?> сообщение (код действует 10 минут):</p>
    <p class="code">/bind <?= e($bindCode) ?></p>
    <p>Затем нажмите «Проверить».</p>
    <?php endif ?>
    <form method="post" action="<?= $base ?>api/auth.php" class="row">
        <?= csrf_field() ?>
        <?php if (!$bindCode): ?><button class="btn" name="action" value="bind_start">Получить код привязки</button><?php endif ?>
        <button class="btn btn--light" name="action" value="bind_check">Проверить</button>
        <?php if ($chat): ?><button class="link" name="action" value="unbind">Отвязать</button><?php endif ?>
    </form>
    <?php endif ?>
</section>
