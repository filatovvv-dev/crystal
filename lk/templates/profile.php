<?php defined('LK_DIR') || exit; ?>
<h1>Профиль</h1>
<section class="card narrow">
    <p><b><?= e($user['name']) ?></b><br><?= e($user['email']) ?><br><?= e($user['phone']) ?></p>
    <p>Коды входа приходят на почту.</p>
</section>
