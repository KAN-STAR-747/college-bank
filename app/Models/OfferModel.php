<?php
declare(strict_types=1);

/** Данные публичного каталога. Модель не формирует HTML. */
final class OfferModel
{
    public function __construct(private PDO $pdo) {}

    public function categories(): array
    {
        return $this->pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    }

    public function categoryExists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM categories WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetchColumn() !== false;
    }

    public function getActive(
        ?int $categoryId, string $search, string $type, string $sort,
        string $direction, int $page, int $pageSize
    ): array {
        [$where, $params] = $this->filters($categoryId, $search, $type);
        $sql = 'SELECT o.id, o.user_id, o.category_id, o.type, o.title, o.description, o.status,
                       o.created_at, o.updated_at, c.name AS category_name, u.name AS author_name
                FROM offers o
                JOIN categories c ON c.id = o.category_id
                JOIN users u ON u.id = o.user_id
                WHERE ' . implode(' AND ', $where);
        $columns = ['created_at' => 'o.created_at', 'title' => 'o.title'];
        $column = $columns[$sort] ?? $columns['created_at'];
        $order = $direction === 'asc' ? 'ASC' : 'DESC';
        $pageSize = max(1, min(100, $pageSize));
        $offset = (max(1, $page) - 1) * $pageSize;
        $sql .= " ORDER BY $column $order, o.id $order LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        $this->bindFilters($stmt, $params);
        $stmt->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countActive(?int $categoryId, string $search, string $type): int
    {
        [$where, $params] = $this->filters($categoryId, $search, $type);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM offers o WHERE ' . implode(' AND ', $where));
        $this->bindFilters($stmt, $params);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    private function filters(?int $categoryId, string $search, string $type): array
    {
        $where = ['o.status = :status'];
        $params = [':status' => 'active'];
        if ($categoryId !== null && $this->categoryExists($categoryId)) {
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
            foreach ([':title_search', ':description_search', ':author_search'] as $name) {
                $params[$name] = '%' . $search . '%';
            }
        }
        return [$where, $params];
    }

    private function bindFilters(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}
