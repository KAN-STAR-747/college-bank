<article class="card offer-detail">
    <?php if (!empty($success)): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>
    <?php if (!empty($notice)): ?><div class="alert alert--info" role="status"><?= e($notice) ?></div><?php endif; ?>
    <p class="offer-card__meta"><span class="chip"><?= e(offer_type_label($offer['type'])) ?></span><span class="chip"><?= e($offer['category_name']) ?></span> · Автор: <?= e($offer['author_name']) ?> · <?= e(date('d.m.Y H:i', strtotime($offer['created_at']))) ?></p>
    <div class="offer-detail__heading">
        <h1><?= e($offer['title']) ?></h1>
        <?php if ($offer['status'] === 'hidden'): ?><span class="status-badge">Скрыто</span><?php endif; ?>
    </div>
    <div class="offer-detail__text"><?= nl2br(e($offer['description'])) ?></div>
    <p class="muted offer-updated">Обновлено: <?= e(date('d.m.Y H:i', strtotime($offer['updated_at']))) ?></p>

    <?php if ($isOwner): ?>
        <div class="actions">
            <a class="btn" href="/offers/<?= (int) $offer['id'] ?>/edit">Редактировать</a>
            <a class="btn btn--danger" href="/offers/<?= (int) $offer['id'] ?>/delete">Удалить</a>
            <a class="btn btn--ghost" href="/requests">Мои входящие заявки</a>
        </div>
    <?php elseif ($currentUser && $userRequest): ?>
        <div class="request-state">
            <p>Вы уже отправили заявку. Статус: <strong><?= e(request_status_label($userRequest['status'])) ?></strong></p>
            <a class="text-link" href="/requests">Открыть мои заявки</a>
        </div>
    <?php elseif ($currentUser && $offer['status'] === 'active'): ?>
        <section class="request-form">
            <h2>Откликнуться на предложение</h2>
            <?php if ($requestErrors): ?>
                <div class="alert alert--error" role="alert">
                    <?= isset($requestErrors['form']) ? e($requestErrors['form']) : 'Проверьте текст сообщения.' ?>
                </div>
            <?php endif; ?>
            <form method="post" action="/offers/<?= (int) $offer['id'] ?>/requests" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="field">
                    <label class="field__label" for="request-message">Сообщение автору</label>
                    <textarea class="field__input <?= isset($requestErrors['message']) ? 'field__input--error' : '' ?>" id="request-message" name="message" rows="4" maxlength="<?= REQUEST_MESSAGE_MAX ?>" aria-describedby="request-message-hint" <?= isset($requestErrors['message']) ? 'aria-invalid="true"' : '' ?>><?= e($requestMessage) ?></textarea>
                    <p class="field__hint" id="request-message-hint">От <?= REQUEST_MESSAGE_MIN ?> до <?= REQUEST_MESSAGE_MAX ?> символов.</p>
                    <?php if (isset($requestErrors['message'])): ?><p class="field__error"><?= e($requestErrors['message']) ?></p><?php endif; ?>
                </div>
                <button class="btn" type="submit">Отправить заявку</button>
            </form>
        </section>
    <?php elseif (!$currentUser): ?>
        <p class="muted">Чтобы откликнуться, <a href="/login">войдите в аккаунт</a>.</p>
    <?php endif; ?>
</article>
<a class="text-link" href="<?= $isOwner ? '/offers/mine' : '/offers' ?>">← <?= $isOwner ? 'К моим публикациям' : 'К каталогу' ?></a>
