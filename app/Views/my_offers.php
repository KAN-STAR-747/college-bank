<section class="page-heading">
    <div>
        <h1>Мои публикации</h1>
        <p class="muted">Здесь можно изменить статус, отредактировать или удалить своё предложение.</p>
    </div>
    <a class="btn" href="/offers/new">Создать предложение</a>
</section>

<?php if (!empty($success)): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>

<?php if (!$offers): ?>
    <section class="card empty-state">
        <h2>Вы ещё ничего не публиковали</h2>
        <p class="muted">Создайте предложение, чтобы поделиться знаниями с другими студентами.</p>
        <a class="btn" href="/offers/new">Создать предложение</a>
    </section>
<?php else: ?>
    <section class="offer-list" aria-label="Мои предложения">
        <?php foreach ($offers as $offer): ?>
            <article class="card offer-card">
                <p class="offer-card__meta"><span class="chip"><?= e(offer_type_label($offer['type'])) ?></span><span class="chip"><?= e($offer['category_name']) ?></span>
                    <span class="status-badge <?= $offer['status'] === 'active' ? 'status-badge--active' : '' ?>"><?= $offer['status'] === 'active' ? 'Опубликовано' : 'Скрыто' ?></span>
                </p>
                <h2><a href="/offers/<?= (int) $offer['id'] ?>"><?= e($offer['title']) ?></a></h2>
                <p class="offer-card__description"><?= e(mb_strimwidth($offer['description'], 0, 220, '…', 'UTF-8')) ?></p>
                <div class="actions">
                    <a class="text-link" href="/offers/<?= (int) $offer['id'] ?>/edit">Редактировать</a>
                    <a class="text-link text-link--danger" href="/offers/<?= (int) $offer['id'] ?>/delete">Удалить</a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
