<?php
declare(strict_types=1);

/** Серверная проверка и запросы для CRUD публикаций помощи. */

const OFFER_TITLE_MIN = 5;
const OFFER_TITLE_MAX = 100;
const OFFER_DESCRIPTION_MIN = 20;
const OFFER_DESCRIPTION_MAX = 2000;

function offer_categories(): array
{
    return db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
}

function normalize_offer(array $input): array
{
    $title = is_string($input['title'] ?? null) ? $input['title'] : '';
    $description = is_string($input['description'] ?? null) ? $input['description'] : '';
    $category = is_string($input['category_id'] ?? null) || is_int($input['category_id'] ?? null)
        ? (string) $input['category_id']
        : '';
    $status = is_string($input['status'] ?? null) ? $input['status'] : 'active';

    return [
        'title' => trim((string) preg_replace('/\s+/u', ' ', $title)),
        'description' => trim(str_replace("\r\n", "\n", $description)),
        'category_id' => $category,
        'status' => $status,
    ];
}

function validate_offer(array $data): array
{
    $errors = [];
    $titleLength = mb_strlen($data['title']);
    if ($data['title'] === '') {
        $errors['title'] = 'Введите заголовок.';
    } elseif ($titleLength < OFFER_TITLE_MIN || $titleLength > OFFER_TITLE_MAX) {
        $errors['title'] = 'Заголовок должен содержать от ' . OFFER_TITLE_MIN . ' до ' . OFFER_TITLE_MAX . ' символов.';
    }

    $descriptionLength = mb_strlen($data['description']);
    if ($data['description'] === '') {
        $errors['description'] = 'Опишите предложение.';
    } elseif ($descriptionLength < OFFER_DESCRIPTION_MIN || $descriptionLength > OFFER_DESCRIPTION_MAX) {
        $errors['description'] = 'Описание должно содержать от ' . OFFER_DESCRIPTION_MIN . ' до ' . OFFER_DESCRIPTION_MAX . ' символов.';
    }

    $categoryId = filter_var($data['category_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($categoryId === false || !category_exists((int) $categoryId)) {
        $errors['category_id'] = 'Выберите категорию из списка.';
    }

    if (!in_array($data['status'], ['active', 'hidden'], true)) {
        $errors['status'] = 'Выберите корректный статус публикации.';
    }

    return $errors;
}

function category_exists(int $categoryId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM categories WHERE id = :id');
    $stmt->execute([':id' => $categoryId]);
    return $stmt->fetchColumn() !== false;
}

/** Публичный каталог показывает только активные публикации. */
function list_active_offers(?int $categoryId = null, string $search = ''): array
{
    $sql = 'SELECT o.id, o.user_id, o.category_id, o.title, o.description, o.status,
                   o.created_at, o.updated_at, c.name AS category_name, u.name AS author_name
            FROM offers o
            JOIN categories c ON c.id = o.category_id
            JOIN users u ON u.id = o.user_id
            WHERE o.status = :status';
    $params = [':status' => 'active'];

    if ($categoryId !== null && category_exists($categoryId)) {
        $sql .= ' AND o.category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }
    if ($search !== '') {
        $sql .= ' AND (o.title LIKE :search OR o.description LIKE :search OR u.name LIKE :search)';
        $params[':search'] = '%' . $search . '%';
    }

    $sql .= ' ORDER BY o.created_at DESC, o.id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function list_user_offers(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT o.id, o.title, o.description, o.status, o.created_at, o.updated_at,
                c.name AS category_name
         FROM offers o JOIN categories c ON c.id = o.category_id
         WHERE o.user_id = :user_id ORDER BY o.updated_at DESC, o.id DESC'
    );
    $stmt->execute([':user_id' => $userId]);
    return $stmt->fetchAll();
}

function find_offer_by_id(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT o.id, o.user_id, o.category_id, o.title, o.description, o.status,
                o.created_at, o.updated_at, c.name AS category_name, u.name AS author_name
         FROM offers o
         JOIN categories c ON c.id = o.category_id
         JOIN users u ON u.id = o.user_id
         WHERE o.id = :id'
    );
    $stmt->execute([':id' => $id]);
    $offer = $stmt->fetch();
    return $offer === false ? null : $offer;
}

function create_offer(int $userId, array $data): int
{
    $stmt = db()->prepare(
        "INSERT INTO offers (user_id, category_id, title, description, status, created_at, updated_at)
         VALUES (:user_id, :category_id, :title, :description, :status,
                 datetime('now', 'localtime'), datetime('now', 'localtime'))"
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':category_id' => (int) $data['category_id'],
        ':title' => $data['title'],
        ':description' => $data['description'],
        ':status' => $data['status'],
    ]);
    return (int) db()->lastInsertId();
}

/** Обновление атомарно ограничено владельцем из сессии. */
function update_offer_for_user(int $id, int $userId, array $data): bool
{
    $stmt = db()->prepare(
        "UPDATE offers SET category_id = :category_id, title = :title, description = :description,
                           status = :status, updated_at = datetime('now', 'localtime')
         WHERE id = :id AND user_id = :user_id"
    );
    $stmt->execute([
        ':category_id' => (int) $data['category_id'],
        ':title' => $data['title'],
        ':description' => $data['description'],
        ':status' => $data['status'],
        ':id' => $id,
        ':user_id' => $userId,
    ]);
    return $stmt->rowCount() > 0;
}

function delete_offer_for_user(int $id, int $userId): bool
{
    $stmt = db()->prepare('DELETE FROM offers WHERE id = :id AND user_id = :user_id');
    $stmt->execute([':id' => $id, ':user_id' => $userId]);
    return $stmt->rowCount() > 0;
}
