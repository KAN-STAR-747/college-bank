<?php
declare(strict_types=1);

/** Серверная проверка и запросы для CRUD публикаций помощи. */

const OFFER_TITLE_MIN = 5;
const OFFER_TITLE_MAX = 100;
const OFFER_DESCRIPTION_MIN = 20;
const OFFER_DESCRIPTION_MAX = 2000;
const OFFERS_PER_PAGE = 10;
const OFFER_TYPE_LABELS = [
    'help' => 'Предлагаю помощь',
    'skill' => 'Обмен навыками',
    'request' => 'Ищу помощь',
];

function offer_type_label(string $type): string
{
    return OFFER_TYPE_LABELS[$type] ?? 'Неизвестный тип';
}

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
    $type = is_string($input['type'] ?? null) ? $input['type'] : 'help';
    $status = is_string($input['status'] ?? null) ? $input['status'] : 'active';

    return [
        'title' => trim((string) preg_replace('/\s+/u', ' ', $title)),
        'description' => trim(str_replace("\r\n", "\n", $description)),
        'category_id' => $category,
        'type' => $type,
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

    if (!array_key_exists($data['type'], OFFER_TYPE_LABELS)) {
        $errors['type'] = 'Выберите тип публикации из списка.';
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
function list_active_offers(
    ?int $categoryId = null,
    string $search = '',
    string $type = '',
    string $sort = 'created_at',
    string $direction = 'desc',
    int $page = 1,
    int $pageSize = 10
): array
{
    [$where, $params] = active_offer_filters($categoryId, $search, $type);
    $sql = 'SELECT o.id, o.user_id, o.category_id, o.type, o.title, o.description, o.status,
                   o.created_at, o.updated_at, c.name AS category_name, u.name AS author_name
            FROM offers o
            JOIN categories c ON c.id = o.category_id
            JOIN users u ON u.id = o.user_id
            WHERE ' . implode(' AND ', $where);

    $sortColumns = ['created_at' => 'o.created_at', 'title' => 'o.title'];
    $sortColumn = $sortColumns[$sort] ?? $sortColumns['created_at'];
    $sortDirection = $direction === 'asc' ? 'ASC' : 'DESC';
    $page = max(1, $page);
    $pageSize = max(1, min(100, $pageSize));
    $offset = ($page - 1) * $pageSize;
    $sql .= " ORDER BY $sortColumn $sortDirection, o.id $sortDirection LIMIT :limit OFFSET :offset";
    $stmt = db()->prepare($sql);
    bind_offer_filters($stmt, $params);
    $stmt->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function count_active_offers(?int $categoryId = null, string $search = '', string $type = ''): int
{
    [$where, $params] = active_offer_filters($categoryId, $search, $type);
    $stmt = db()->prepare('SELECT COUNT(*) FROM offers o WHERE ' . implode(' AND ', $where));
    bind_offer_filters($stmt, $params);
    $stmt->execute();
    return (int) $stmt->fetchColumn();
}

/** Условия и параметры общие для каталога и подсчёта страниц. */
function active_offer_filters(?int $categoryId, string $search, string $type): array
{
    $where = ['o.status = :status'];
    $params = [':status' => 'active'];
    if ($categoryId !== null && category_exists($categoryId)) {
        $where[] = 'o.category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }
    if (array_key_exists($type, OFFER_TYPE_LABELS)) {
        $where[] = 'o.type = :type';
        $params[':type'] = $type;
    }
    if ($search !== '') {
        $where[] = '(o.title LIKE :title_search OR o.description LIKE :description_search
                     OR EXISTS (SELECT 1 FROM users search_author
                                WHERE search_author.id = o.user_id AND search_author.name LIKE :author_search))';
        $params[':title_search'] = '%' . $search . '%';
        $params[':description_search'] = '%' . $search . '%';
        $params[':author_search'] = '%' . $search . '%';
    }
    return [$where, $params];
}

function bind_offer_filters(PDOStatement $stmt, array $params): void
{
    foreach ($params as $name => $value) {
        $stmt->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
}

function list_user_offers(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT o.id, o.type, o.title, o.description, o.status, o.created_at, o.updated_at,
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
        'SELECT o.id, o.user_id, o.category_id, o.type, o.title, o.description, o.status,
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
        "INSERT INTO offers (user_id, category_id, type, title, description, status, created_at, updated_at)
         VALUES (:user_id, :category_id, :type, :title, :description, :status,
                 datetime('now', 'localtime'), datetime('now', 'localtime'))"
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':category_id' => (int) $data['category_id'],
        ':type' => $data['type'],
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
        "UPDATE offers SET category_id = :category_id, type = :type, title = :title, description = :description,
                           status = :status, updated_at = datetime('now', 'localtime')
         WHERE id = :id AND user_id = :user_id"
    );
    $stmt->execute([
        ':category_id' => (int) $data['category_id'],
        ':type' => $data['type'],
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
