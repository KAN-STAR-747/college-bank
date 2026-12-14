<section class="page-heading">
    <div>
        <h1>Предложения помощи</h1>
        <p class="muted">Найдите помощь по предмету или поделитесь своими знаниями.</p>
    </div>
    <?php if (current_user()): ?>
        <a class="btn" href="/offers/new">Создать предложение</a>
    <?php endif; ?>
</section>

<section class="card">
    <form method="get" action="/offers" class="filters">
        <div class="field">
            <label class="field__label" for="q">Поиск</label>
            <input class="field__input" type="search" id="q" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Тема или имя автора">
        </div>
        <div class="field">
            <label class="field__label" for="type">Тип</label>
            <select class="field__input" id="type" name="type">
                <option value="">Все типы</option>
                <?php foreach (OFFER_TYPE_LABELS as $typeValue => $typeLabel): ?>
                    <option value="<?= e($typeValue) ?>" <?= $typeValue === $selectedType ? 'selected' : '' ?>><?= e($typeLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label class="field__label" for="category_id">Предмет</label>
            <select class="field__input" id="category_id" name="category_id">
                <option value="">Все предметы</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>" <?= (string) $category['id'] === $selectedCategory ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label class="field__label" for="sort">Сортировать по</label>
            <select class="field__input" id="sort" name="sort">
                <option value="created_at" <?= $selectedSort === 'created_at' ? 'selected' : '' ?>>Дате создания</option>
                <option value="title" <?= $selectedSort === 'title' ? 'selected' : '' ?>>Заголовку</option>
            </select>
        </div>
        <div class="field">
            <label class="field__label" for="dir">Направление</label>
            <select class="field__input" id="dir" name="dir">
                <option value="desc" <?= $selectedDirection === 'desc' ? 'selected' : '' ?>>По убыванию</option>
                <option value="asc" <?= $selectedDirection === 'asc' ? 'selected' : '' ?>>По возрастанию</option>
            </select>
        </div>
        <button class="btn" type="submit">Найти</button>
        <?php if ($search !== '' || $selectedCategory !== '' || $selectedType !== '' || $selectedSort !== 'created_at' || $selectedDirection !== 'desc'): ?>
            <a class="btn btn--ghost" href="/offers">Сбросить</a>
        <?php endif; ?>
    </form>
</section>

<?php if (!$offers): ?>
    <section class="card empty-state">
        <h2>Пока нет подходящих предложений</h2>
        <p class="muted">Попробуйте изменить фильтры или создайте первую публикацию.</p>
        <?php if (current_user()): ?><a class="btn" href="/offers/new">Создать предложение</a><?php endif; ?>
    </section>
<?php else: ?>
    <section class="offer-list" aria-label="Список предложений">
        <?php foreach ($offers as $offer): ?>
            <article class="card offer-card">
                <p class="offer-card__meta"><span class="chip"><?= e(offer_type_label($offer['type'])) ?></span><span class="chip"><?= e($offer['category_name']) ?></span> · <?= e($offer['author_name']) ?> · <?= e(date('d.m.Y', strtotime($offer['created_at']))) ?></p>
                <h2><a href="/offers/<?= (int) $offer['id'] ?>"><?= e($offer['title']) ?></a></h2>
                <p class="offer-card__description"><?= e(mb_strimwidth($offer['description'], 0, 220, '…', 'UTF-8')) ?></p>
                <a class="text-link" href="/offers/<?= (int) $offer['id'] ?>">Подробнее →</a>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
