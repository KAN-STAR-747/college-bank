<?php
declare(strict_types=1);

/** Обрабатывает запрос каталога и передаёт данные представлению. */
final class OfferController
{
    public function __construct(private OfferModel $model) {}

    public function index(): void
    {
        $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $search = mb_substr($search, 0, 100);
        $categoryValue = is_string($_GET['category_id'] ?? null) ? $_GET['category_id'] : '';
        $categoryId = filter_var($categoryValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $categoryId = $categoryId === false ? null : (int) $categoryId;
        if ($categoryId !== null && !$this->model->categoryExists($categoryId)) {
            $categoryId = null;
        }
        $type = is_string($_GET['type'] ?? null) ? $_GET['type'] : '';
        if (!array_key_exists($type, OFFER_TYPE_LABELS)) {
            $type = '';
        }
        $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : 'created_at';
        if (!in_array($sort, ['created_at', 'title'], true)) {
            $sort = 'created_at';
        }
        $direction = is_string($_GET['dir'] ?? null) && $_GET['dir'] === 'asc' ? 'asc' : 'desc';
        $pageValue = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $requestedPage = $pageValue === false ? 1 : (int) $pageValue;
        $totalOffers = $this->model->countActive($categoryId, $search, $type);
        $totalPages = max(1, (int) ceil($totalOffers / OFFERS_PER_PAGE));
        $page = min($requestedPage, $totalPages);

        render('offers/index', [
            'pageTitle' => 'Предложения помощи',
            'offers' => $this->model->getActive($categoryId, $search, $type, $sort, $direction, $page, OFFERS_PER_PAGE),
            'categories' => $this->model->categories(),
            'search' => $search,
            'selectedCategory' => $categoryId === null ? '' : (string) $categoryId,
            'selectedType' => $type,
            'selectedSort' => $sort,
            'selectedDirection' => $direction,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'totalOffers' => $totalOffers,
            'canCreate' => current_user() !== null,
        ]);
    }
}
