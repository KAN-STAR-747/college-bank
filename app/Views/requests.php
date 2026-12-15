<section class="page-heading">
    <div>
        <h1>Заявки на сотрудничество</h1>
        <p class="muted">Просматривайте отклики на свои публикации и следите за отправленными заявками.</p>
    </div>
    <a class="btn btn--ghost" href="/offers">К каталогу</a>
</section>

<?php if (!empty($success)): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>

<section class="requests-section">
    <h2>Входящие</h2>
    <?php if (!$incoming): ?>
        <div class="card empty-state"><p class="muted">Пока нет входящих заявок.</p></div>
    <?php else: ?>
        <div class="request-list">
            <?php foreach ($incoming as $request): ?>
                <article class="card request-card">
                    <div class="request-card__heading">
                        <div>
                            <p class="offer-card__meta"><span class="chip"><?= e(offer_type_label($request['offer_type'])) ?></span><span class="chip"><?= e($request['category_name']) ?></span></p>
                            <h3><a href="/offers/<?= (int) $request['offer_id'] ?>"><?= e($request['offer_title']) ?></a></h3>
                        </div>
                        <span class="status-badge <?= $request['status'] === 'accepted' ? 'status-badge--active' : '' ?>"><?= e(request_status_label($request['status'])) ?></span>
                    </div>
                    <p class="muted">Отправитель: <strong><?= e($request['sender_name']) ?></strong> · <?= e(date('d.m.Y H:i', strtotime($request['created_at']))) ?></p>
                    <div class="request-message"><?= nl2br(e($request['message'])) ?></div>
                    <?php if ($request['status'] === 'pending'): ?>
                        <div class="actions">
                            <form method="post" action="/requests/<?= (int) $request['id'] ?>/accept">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <button class="btn" type="submit">Принять</button>
                            </form>
                            <form method="post" action="/requests/<?= (int) $request['id'] ?>/reject">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <button class="btn btn--ghost" type="submit">Отклонить</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="requests-section">
    <h2>Исходящие</h2>
    <?php if (!$outgoing): ?>
        <div class="card empty-state"><p class="muted">Вы ещё не отправляли заявки.</p></div>
    <?php else: ?>
        <div class="request-list">
            <?php foreach ($outgoing as $request): ?>
                <article class="card request-card">
                    <div class="request-card__heading">
                        <div>
                            <p class="offer-card__meta"><span class="chip"><?= e(offer_type_label($request['offer_type'])) ?></span><span class="chip"><?= e($request['category_name']) ?></span></p>
                            <h3><a href="/offers/<?= (int) $request['offer_id'] ?>"><?= e($request['offer_title']) ?></a></h3>
                        </div>
                        <span class="status-badge <?= $request['status'] === 'accepted' ? 'status-badge--active' : '' ?>"><?= e(request_status_label($request['status'])) ?></span>
                    </div>
                    <p class="muted">Автор: <strong><?= e($request['receiver_name']) ?></strong> · <?= e(date('d.m.Y H:i', strtotime($request['created_at']))) ?></p>
                    <div class="request-message"><?= nl2br(e($request['message'])) ?></div>
                    <?php if ($request['status'] === 'pending'): ?>
                        <form method="post" action="/requests/<?= (int) $request['id'] ?>/cancel">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button class="btn btn--ghost" type="submit">Отменить заявку</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
