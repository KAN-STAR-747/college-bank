<?php
/** @var array $old */
/** @var array $errors */
$fieldClass = fn(string $f) => isset($errors[$f]) ? 'field__input field__input--error' : 'field__input';
?>
<section class="card card--form card--wide">
    <h1>Редактирование профиля</h1>
    <p class="muted">Email изменить нельзя. Навыки перечисляйте через запятую.</p>

    <?php if (isset($errors['form'])): ?>
        <div class="alert alert--error" role="alert"><?= e($errors['form']) ?></div>
    <?php elseif ($errors): ?>
        <div class="alert alert--error" role="alert">Исправьте ошибки в отмеченных полях.</div>
    <?php endif; ?>

    <!-- novalidate: проверка выполняется на сервере (PHP) -->
    <form method="post" action="/profile/edit" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="field">
            <label class="field__label" for="name">Имя</label>
            <input class="<?= $fieldClass('name') ?>" type="text" id="name" name="name"
                   value="<?= e($old['name']) ?>" maxlength="50"
                   <?= isset($errors['name']) ? 'aria-invalid="true" aria-describedby="name-error"' : '' ?>>
            <?php if (isset($errors['name'])): ?>
                <p class="field__error" id="name-error"><?= e($errors['name']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label class="field__label" for="bio">О себе</label>
            <textarea class="<?= $fieldClass('bio') ?>" id="bio" name="bio" rows="4"
                      <?= isset($errors['bio']) ? 'aria-invalid="true" aria-describedby="bio-error"' : '' ?>><?= e($old['bio']) ?></textarea>
            <?php if (isset($errors['bio'])): ?>
                <p class="field__error" id="bio-error"><?= e($errors['bio']) ?></p>
            <?php else: ?>
                <p class="field__hint">Не более <?= BIO_MAX ?> символов.</p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label class="field__label" for="skills">Навыки</label>
            <input class="<?= $fieldClass('skills') ?>" type="text" id="skills" name="skills"
                   value="<?= e($old['skills']) ?>" placeholder="SQL, Python, математика"
                   <?= isset($errors['skills']) ? 'aria-invalid="true" aria-describedby="skills-error"' : '' ?>>
            <?php if (isset($errors['skills'])): ?>
                <p class="field__error" id="skills-error"><?= e($errors['skills']) ?></p>
            <?php else: ?>
                <p class="field__hint">Не более <?= SKILLS_MAX ?> символов, через запятую.</p>
            <?php endif; ?>
        </div>

        <button class="btn" type="submit">Сохранить</button>
        <a class="btn btn--ghost" href="/profile">Отмена</a>
    </form>
</section>
