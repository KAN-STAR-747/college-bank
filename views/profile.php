<?php
/** @var array $user */
?>
<section class="card card--form card--wide">
    <?php if (!empty($success)): ?>
        <div class="alert alert--success" role="status"><?= e($success) ?></div>
    <?php endif; ?>
    <h1>Личный кабинет</h1>
    <p class="muted">Эта страница доступна только после входа.</p>
    <dl class="details">
        <dt>Имя</dt>
        <dd><?= e($user['name']) ?></dd>
        <dt>Email</dt>
        <dd><?= e($user['email']) ?></dd>
        <dt>О себе</dt>
        <dd class="details__text"><?= $user['bio'] !== '' ? nl2br(e($user['bio'])) : '<span class="muted-inline">не заполнено</span>' ?></dd>
        <dt>Навыки</dt>
        <dd>
            <?php $skills = skills_list($user['skills']); ?>
            <?php if ($skills): ?>
                <ul class="chips chips--inline">
                    <?php foreach ($skills as $skill): ?>
                        <li class="chip"><?= e($skill) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <span class="muted-inline">не заполнено</span>
            <?php endif; ?>
        </dd>
        <dt>Дата регистрации</dt>
        <dd><?= e(date('d.m.Y H:i', strtotime($user['created_at']))) ?></dd>
    </dl>
    <div class="actions">
        <a class="btn" href="/profile/edit">Редактировать профиль</a>
        <form method="post" action="/logout" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="btn btn--ghost">Выйти из аккаунта</button>
        </form>
    </div>
</section>
