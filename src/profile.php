<?php
declare(strict_types=1);

/**
 * Профиль пользователя: нормализация и серверная проверка данных формы редактирования.
 * Имя обязательно; «О себе» и навыки необязательны.
 */

const BIO_MAX = 500;
const SKILLS_MAX = 200;

/** Приводит данные формы к единому виду. Поля user_id и любые лишние поля игнорируются. */
function normalize_profile(array $input): array
{
    $name = is_string($input['name'] ?? null) ? $input['name'] : '';
    $bio = is_string($input['bio'] ?? null) ? $input['bio'] : '';
    $skills = is_string($input['skills'] ?? null) ? $input['skills'] : '';

    return [
        'name'   => trim((string) preg_replace('/\s+/u', ' ', $name)),
        'bio'    => trim(str_replace("\r\n", "\n", $bio)),
        'skills' => trim((string) preg_replace('/\s+/u', ' ', $skills)),
    ];
}

/** Возвращает массив ошибок вида ['поле' => 'текст']. */
function validate_profile(array $data): array
{
    $errors = [];

    $nameLength = mb_strlen($data['name']);
    if ($data['name'] === '') {
        $errors['name'] = 'Введите имя.';
    } elseif ($nameLength < NAME_MIN || $nameLength > NAME_MAX) {
        $errors['name'] = 'Имя должно содержать от ' . NAME_MIN . ' до ' . NAME_MAX . ' символов.';
    } elseif (!preg_match('/^\p{L}[\p{L}\- ]*$/u', $data['name'])) {
        $errors['name'] = 'Имя может содержать только буквы, пробел и дефис.';
    }

    if (mb_strlen($data['bio']) > BIO_MAX) {
        $errors['bio'] = 'Текст «О себе» не должен быть длиннее ' . BIO_MAX . ' символов.';
    }
    if (mb_strlen($data['skills']) > SKILLS_MAX) {
        $errors['skills'] = 'Список навыков не должен быть длиннее ' . SKILLS_MAX . ' символов.';
    }

    return $errors;
}

/** Навыки через запятую → массив для вывода. */
function skills_list(string $skills): array
{
    $items = array_map('trim', explode(',', $skills));
    return array_values(array_filter($items, fn($s) => $s !== ''));
}
