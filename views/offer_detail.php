<article class="card offer-detail">
    <?php if (!empty($success)): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>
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
        </div>
    <?php endif; ?>
</article>
<a class="text-link" href="<?= $isOwner ? '/offers/mine' : '/offers' ?>">← <?= $isOwner ? 'К моим публикациям' : 'К каталогу' ?></a>
