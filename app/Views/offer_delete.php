<section class="card card--form">
    <h1>Удалить предложение?</h1>
    <p>Публикация «<strong><?= e($offer['title']) ?></strong>» будет удалена. Связанные с ней заявки также будут удалены.</p>
    <p class="muted">Это действие нельзя отменить.</p>
    <form method="post" action="/offers/<?= (int) $offer['id'] ?>/delete">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button class="btn btn--danger" type="submit">Да, удалить</button>
        <a class="btn btn--ghost" href="/offers/<?= (int) $offer['id'] ?>">Отмена</a>
    </form>
</section>
