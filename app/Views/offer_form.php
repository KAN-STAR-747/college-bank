<?php
$fieldClass = fn(string $field) => isset($errors[$field]) ? 'field__input field__input--error' : 'field__input';
$action = $isEdit ? '/offers/' . (int) $offerId . '/edit' : '/offers/create';
?>
<section class="card card--form card--wide">
    <h1><?= $isEdit ? 'Редактировать предложение' : 'Новое предложение помощи' ?></h1>
    <p class="muted">Заполните карточку. Публикация появится в каталоге после сохранения.</p>

    <?php if (isset($errors['form'])): ?>
        <div class="alert alert--error" role="alert"><?= e($errors['form']) ?></div>
    <?php elseif ($errors): ?>
        <div class="alert alert--error" role="alert">Исправьте ошибки в отмеченных полях.</div>
    <?php endif; ?>

    <form method="post" action="<?= e($action) ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="field">
            <label class="field__label" for="title">Заголовок</label>
            <input class="<?= $fieldClass('title') ?>" type="text" id="title" name="title" value="<?= e($old['title']) ?>" maxlength="<?= OFFER_TITLE_MAX ?>" aria-describedby="title-hint" <?= isset($errors['title']) ? 'aria-invalid="true"' : '' ?>>
            <p class="field__hint" id="title-hint">От <?= OFFER_TITLE_MIN ?> до <?= OFFER_TITLE_MAX ?> символов. Например: «Помогу разобраться с SQL».</p>
            <?php if (isset($errors['title'])): ?><p class="field__error"><?= e($errors['title']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label class="field__label" for="type">Тип публикации</label>
            <select class="<?= $fieldClass('type') ?>" id="type" name="type" <?= isset($errors['type']) ? 'aria-invalid="true"' : '' ?>>
                <?php foreach (OFFER_TYPE_LABELS as $typeValue => $typeLabel): ?>
                    <option value="<?= e($typeValue) ?>" <?= $old['type'] === $typeValue ? 'selected' : '' ?>><?= e($typeLabel) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['type'])): ?><p class="field__error"><?= e($errors['type']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label class="field__label" for="category_id">Предмет</label>
            <select class="<?= $fieldClass('category_id') ?>" id="category_id" name="category_id" <?= isset($errors['category_id']) ? 'aria-invalid="true"' : '' ?>>
                <option value="">Выберите предмет</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>" <?= (string) $category['id'] === $old['category_id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['category_id'])): ?><p class="field__error"><?= e($errors['category_id']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label class="field__label" for="description">Описание</label>
            <textarea class="<?= $fieldClass('description') ?>" id="description" name="description" rows="7" maxlength="<?= OFFER_DESCRIPTION_MAX ?>" aria-describedby="description-hint" <?= isset($errors['description']) ? 'aria-invalid="true"' : '' ?>><?= e($old['description']) ?></textarea>
            <p class="field__hint" id="description-hint">От <?= OFFER_DESCRIPTION_MIN ?> до <?= OFFER_DESCRIPTION_MAX ?> символов.</p>
            <?php if (isset($errors['description'])): ?><p class="field__error"><?= e($errors['description']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label class="field__label" for="status">Статус</label>
            <select class="field__input" id="status" name="status">
                <option value="active" <?= $old['status'] === 'active' ? 'selected' : '' ?>>Опубликовано</option>
                <option value="hidden" <?= $old['status'] === 'hidden' ? 'selected' : '' ?>>Скрыто</option>
            </select>
            <?php if (isset($errors['status'])): ?><p class="field__error"><?= e($errors['status']) ?></p><?php endif; ?>
        </div>

        <button class="btn" type="submit"><?= $isEdit ? 'Сохранить изменения' : 'Создать предложение' ?></button>
        <a class="btn btn--ghost" href="<?= $isEdit ? '/offers/' . (int) $offerId : '/offers' ?>">Отмена</a>
    </form>
</section>
