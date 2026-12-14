<?php
declare(strict_types=1);

/**
 * Единая точка входа (front controller).
 * Запуск: php -S localhost:8000 -t public
 * Схема обработки: Запрос → проверка CSRF → валидация → обращение к БД → формирование ответа → HTML.
 * Маршруты: главная, авторизация, профиль и CRUD предложений помощи.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

// На странице показываем нейтральное сообщение, детали ошибки остаются в серверном логе.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
set_exception_handler(static function (Throwable $error): void {
    error_log('[College.Bank] ' . (string) $error);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><html lang="ru"><meta charset="UTF-8"><title>Ошибка</title>'
        . '<body><main><h1>Не удалось обработать запрос</h1>'
        . '<p>Произошла ошибка. Попробуйте ещё раз позже.</p><a href="/">Вернуться на главную</a>'
        . '</main></body></html>';
});

// Сессия: cookie недоступна скриптам и не отправляется с чужих сайтов
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_name('CBSESSID');
session_start();

// Заголовки безопасности. script-src 'none' — на сайте нет и не может выполняться JavaScript
header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';

// ---------- Маршруты ----------
$routes = [
    'GET /'                  => 'home',
    'GET /register'          => 'register_form',
    'POST /register'         => 'register_submit',
    'GET /login'             => 'login_form',
    'POST /login'            => 'login_submit',
    'POST /logout'           => 'logout',
    'GET /profile'           => 'profile',
    'GET /profile/edit'      => 'profile_edit_form',
    'POST /profile/edit'     => 'profile_edit_submit',
    'GET /offers'            => 'offers_index',
    'GET /offers/new'        => 'offer_create_form',
    'POST /offers/create'    => 'offer_create_submit',
    'GET /offers/mine'       => 'my_offers',
    'GET /requests'          => 'requests_index',
];

$key = $method . ' ' . $path;
if (isset($routes[$key])) {
    $routes[$key]();
    exit;
}

// Путь существует, но метод другой
foreach (array_keys($routes) as $route) {
    if (explode(' ', $route, 2)[1] === $path) {
        header('Allow: ' . implode(', ', array_map(
            fn($r) => explode(' ', $r, 2)[0],
            array_filter(array_keys($routes), fn($r) => explode(' ', $r, 2)[1] === $path)
        )));
        render('error', ['title' => 'Метод не поддерживается', 'message' => 'Этот адрес не принимает такой запрос.'], 405);
        exit;
    }
}

// Маршруты одной публикации. ID всегда сверяется с владельцем из сессии для C/U/D.
$offerRoutes = [
    ['GET', '#^/offers/(\\d+)/edit$#', 'offer_edit_form'],
    ['POST', '#^/offers/(\\d+)/edit$#', 'offer_edit_submit'],
    ['GET', '#^/offers/(\\d+)/delete$#', 'offer_delete_confirm'],
    ['POST', '#^/offers/(\\d+)/delete$#', 'offer_delete_submit'],
    ['POST', '#^/offers/(\\d+)/requests$#', 'request_submit'],
    ['GET', '#^/offers/(\\d+)$#', 'offer_show'],
    ['POST', '#^/requests/(\\d+)/accept$#', 'request_accept'],
    ['POST', '#^/requests/(\\d+)/reject$#', 'request_reject'],
    ['POST', '#^/requests/(\\d+)/cancel$#', 'request_cancel'],
];
foreach ($offerRoutes as [$routeMethod, $pattern, $handler]) {
    if ($method === $routeMethod && preg_match($pattern, $path, $matches)) {
        $handler((int) $matches[1]);
        exit;
    }
}

// Для известных динамических адресов возвращаем 405 и список разрешённых методов.
foreach ($offerRoutes as [, $pattern]) {
    if (preg_match($pattern, $path)) {
        $allowed = [];
        foreach ($offerRoutes as [$routeMethod, $routePattern]) {
            if ($pattern === $routePattern) {
                $allowed[] = $routeMethod;
            }
        }
        header('Allow: ' . implode(', ', array_unique($allowed)));
        render('error', ['title' => 'Метод не поддерживается', 'message' => 'Этот адрес не принимает такой запрос.'], 405);
        exit;
    }
}

render('error', ['title' => 'Страница не найдена', 'message' => 'Проверьте адрес или вернитесь на главную.'], 404);

// ---------- Обработчики ----------

function home(): void
{
    $categories = db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    $usersCount = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    render('home', ['pageTitle' => 'Главная', 'categories' => $categories, 'usersCount' => $usersCount]);
}

function offers_index(): void
{
    $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $search = mb_substr($search, 0, 100);
    $categoryValue = is_string($_GET['category_id'] ?? null) ? $_GET['category_id'] : '';
    $categoryId = filter_var($categoryValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $categoryId = $categoryId === false ? null : (int) $categoryId;
    if ($categoryId !== null && !category_exists($categoryId)) {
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
    $totalOffers = count_active_offers($categoryId, $search, $type);
    $totalPages = max(1, (int) ceil($totalOffers / OFFERS_PER_PAGE));
    $page = min($requestedPage, $totalPages);
    render('offers', [
        'pageTitle' => 'Предложения помощи',
        'offers' => list_active_offers($categoryId, $search, $type, $sort, $direction, $page, OFFERS_PER_PAGE),
        'categories' => offer_categories(),
        'search' => $search,
        'selectedCategory' => $categoryId === null ? '' : (string) $categoryId,
        'selectedType' => $type,
        'selectedSort' => $sort,
        'selectedDirection' => $direction,
        'currentPage' => $page,
        'totalPages' => $totalPages,
        'totalOffers' => $totalOffers,
    ]);
}

function my_offers(): void
{
    $user = require_login();
    render('my_offers', [
        'pageTitle' => 'Мои публикации',
        'offers' => list_user_offers((int) $user['id']),
        'success' => flash_get('success'),
    ]);
}

function offer_create_form(): void
{
    require_login();
    render('offer_form', [
        'pageTitle' => 'Новое предложение',
        'categories' => offer_categories(),
        'old' => ['title' => '', 'description' => '', 'category_id' => '', 'type' => 'help', 'status' => 'active'],
        'errors' => [],
        'isEdit' => false,
        'offerId' => null,
    ]);
}

function offer_create_submit(): void
{
    $user = require_login();
    $data = normalize_offer($_POST);
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $errors = ['form' => 'Срок действия формы истёк. Заполните её ещё раз.'];
        render_offer_form($data, $errors, false, 400);
        return;
    }
    $errors = validate_offer($data);
    if ($errors) {
        render_offer_form($data, $errors, false, 422);
        return;
    }

    $id = create_offer((int) $user['id'], $data);
    flash_set('success', 'Предложение создано.');
    redirect('/offers/' . $id);
}

function offer_show(int $id): void
{
    $offer = find_offer_by_id($id);
    if ($offer === null) {
        render('error', ['title' => 'Публикация не найдена', 'message' => 'Она могла быть удалена или скрыта автором.'], 404);
        return;
    }
    $user = current_user();
    $isOwner = $user !== null && (int) $user['id'] === (int) $offer['user_id'];
    if ($offer['status'] !== 'active' && !$isOwner) {
        render('error', ['title' => 'Публикация не найдена', 'message' => 'Она могла быть удалена или скрыта автором.'], 404);
        return;
    }
    render_offer_detail($offer, $user, [], '', 200, flash_get('success'));
}

function requests_index(): void
{
    $user = require_login();
    render('requests', [
        'pageTitle' => 'Заявки',
        'incoming' => list_incoming_requests((int) $user['id']),
        'outgoing' => list_outgoing_requests((int) $user['id']),
        'success' => flash_get('success'),
    ]);
}

function request_submit(int $offerId): void
{
    $user = require_login();
    $offer = find_offer_by_id($offerId);
    if ($offer === null || $offer['status'] !== 'active') {
        render('error', ['title' => 'Публикация не найдена', 'message' => 'На эту публикацию нельзя отправить заявку.'], 404);
        return;
    }
    if ((int) $offer['user_id'] === (int) $user['id']) {
        render('error', ['title' => 'Нельзя отправить заявку', 'message' => 'Нельзя откликнуться на собственную публикацию.'], 403);
        return;
    }

    $message = normalize_request_message($_POST['message'] ?? null);
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        render_offer_detail($offer, $user, ['form' => 'Срок действия формы истёк. Отправьте заявку ещё раз.'], $message, 400);
        return;
    }
    $errors = validate_request_message($message);
    if ($errors) {
        render_offer_detail($offer, $user, $errors, $message, 422);
        return;
    }

    $created = create_request($offerId, (int) $user['id'], (int) $offer['user_id'], $message);
    if (!$created) {
        flash_set('notice', 'Вы уже отправляли заявку на эту публикацию. Её статус можно посмотреть в заявках.');
        redirect('/offers/' . $offerId);
    }
    flash_set('success', 'Заявка отправлена автору публикации.');
    redirect('/requests');
}

function request_accept(int $requestId): void
{
    update_request_action($requestId, 'accepted', 'receiver');
}

function request_reject(int $requestId): void
{
    update_request_action($requestId, 'rejected', 'receiver');
}

function request_cancel(int $requestId): void
{
    update_request_action($requestId, 'cancelled', 'sender');
}

function update_request_action(int $requestId, string $nextStatus, string $role): void
{
    $user = require_login();
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        render('error', ['title' => 'Форма устарела', 'message' => 'Откройте список заявок и повторите действие.'], 400);
        return;
    }
    $request = find_request_by_id($requestId);
    if ($request === null) {
        render('error', ['title' => 'Заявка не найдена', 'message' => 'Она могла быть удалена.'], 404);
        return;
    }

    $isAllowedUser = $role === 'receiver'
        ? (int) $request['receiver_id'] === (int) $user['id']
        : (int) $request['sender_id'] === (int) $user['id'];
    if (!$isAllowedUser) {
        render('error', ['title' => 'Доступ запрещён', 'message' => 'У вас нет права изменять эту заявку.'], 403);
        return;
    }
    if ($request['status'] !== 'pending') {
        render('error', ['title' => 'Статус уже изменён', 'message' => 'Это действие доступно только для ожидающих заявок.'], 409);
        return;
    }

    $updated = $role === 'receiver'
        ? update_request_status_for_receiver($requestId, (int) $user['id'], $nextStatus)
        : cancel_request_for_sender($requestId, (int) $user['id']);
    if (!$updated) {
        render('error', ['title' => 'Статус уже изменён', 'message' => 'Обновите список заявок и проверьте её текущий статус.'], 409);
        return;
    }

    $message = match ($nextStatus) {
        'accepted' => 'Заявка принята.',
        'rejected' => 'Заявка отклонена.',
        default => 'Заявка отменена.',
    };
    flash_set('success', $message);
    redirect('/requests');
}

function render_offer_detail(
    array $offer,
    ?array $user,
    array $requestErrors = [],
    string $requestMessage = '',
    int $status = 200,
    ?string $success = null
): void {
    $isOwner = $user !== null && (int) $user['id'] === (int) $offer['user_id'];
    $userRequest = $user !== null && !$isOwner
        ? find_request_for_offer_sender((int) $offer['id'], (int) $user['id'])
        : null;
    render('offer_detail', [
        'pageTitle' => $offer['title'],
        'offer' => $offer,
        'isOwner' => $isOwner,
        'currentUser' => $user,
        'userRequest' => $userRequest,
        'requestErrors' => $requestErrors,
        'requestMessage' => $requestMessage,
        'success' => $success,
        'notice' => flash_get('notice'),
    ], $status);
}

function offer_edit_form(int $id): void
{
    $user = require_login();
    $offer = find_offer_by_id($id);
    if ($offer === null) {
        render('error', ['title' => 'Публикация не найдена', 'message' => 'Проверьте адрес или вернитесь в каталог.'], 404);
        return;
    }
    if ((int) $offer['user_id'] !== (int) $user['id']) {
        render('error', ['title' => 'Доступ запрещён', 'message' => 'Редактировать публикацию может только её автор.'], 403);
        return;
    }
    render_offer_form([
        'title' => $offer['title'],
        'description' => $offer['description'],
        'category_id' => (string) $offer['category_id'],
        'type' => $offer['type'],
        'status' => $offer['status'],
    ], [], true, 200, $id);
}

function offer_edit_submit(int $id): void
{
    $user = require_login();
    $offer = find_offer_by_id($id);
    if ($offer === null) {
        render('error', ['title' => 'Публикация не найдена', 'message' => 'Проверьте адрес или вернитесь в каталог.'], 404);
        return;
    }
    if ((int) $offer['user_id'] !== (int) $user['id']) {
        render('error', ['title' => 'Доступ запрещён', 'message' => 'Редактировать публикацию может только её автор.'], 403);
        return;
    }

    $data = normalize_offer($_POST);
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        render_offer_form($data, ['form' => 'Срок действия формы истёк. Отправьте форму ещё раз.'], true, 400, $id);
        return;
    }
    $errors = validate_offer($data);
    if ($errors) {
        render_offer_form($data, $errors, true, 422, $id);
        return;
    }

    update_offer_for_user($id, (int) $user['id'], $data);
    flash_set('success', 'Изменения сохранены.');
    redirect('/offers/' . $id);
}

function offer_delete_confirm(int $id): void
{
    $user = require_login();
    $offer = find_offer_by_id($id);
    if ($offer === null) {
        render('error', ['title' => 'Публикация не найдена', 'message' => 'Проверьте адрес или вернитесь в каталог.'], 404);
        return;
    }
    if ((int) $offer['user_id'] !== (int) $user['id']) {
        render('error', ['title' => 'Доступ запрещён', 'message' => 'Удалить публикацию может только её автор.'], 403);
        return;
    }
    render('offer_delete', ['pageTitle' => 'Удаление предложения', 'offer' => $offer]);
}

function offer_delete_submit(int $id): void
{
    $user = require_login();
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        render('error', ['title' => 'Форма устарела', 'message' => 'Откройте страницу удаления и подтвердите действие ещё раз.'], 400);
        return;
    }
    $offer = find_offer_by_id($id);
    if ($offer === null) {
        render('error', ['title' => 'Публикация не найдена', 'message' => 'Она уже удалена или адрес неверен.'], 404);
        return;
    }
    if ((int) $offer['user_id'] !== (int) $user['id']) {
        render('error', ['title' => 'Доступ запрещён', 'message' => 'Удалить публикацию может только её автор.'], 403);
        return;
    }
    delete_offer_for_user($id, (int) $user['id']);
    flash_set('success', 'Предложение удалено.');
    redirect('/offers/mine');
}

function render_offer_form(array $data, array $errors, bool $isEdit, int $status = 200, ?int $offerId = null): void
{
    render('offer_form', [
        'pageTitle' => $isEdit ? 'Редактирование предложения' : 'Новое предложение',
        'categories' => offer_categories(),
        'old' => $data,
        'errors' => $errors,
        'isEdit' => $isEdit,
        'offerId' => $offerId,
    ], $status);
}

function register_form(): void
{
    if (current_user()) {
        redirect('/profile');
    }
    render('register', [
        'pageTitle' => 'Регистрация',
        'old'       => ['name' => '', 'email' => ''],
        'errors'    => [],
    ]);
}

function register_submit(): void
{
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        render('register', [
            'pageTitle' => 'Регистрация',
            'old'       => ['name' => '', 'email' => ''],
            'errors'    => ['form' => 'Срок действия формы истёк. Заполните её ещё раз.'],
        ], 400);
        return;
    }

    $result = register_user($_POST);

    if (!$result['ok']) {
        render('register', [
            'pageTitle' => 'Регистрация',
            'old'       => ['name' => $result['data']['name'], 'email' => $result['data']['email']],
            'errors'    => $result['errors'],
        ], 422);
        return;
    }

    // Post/Redirect/Get: после успешной регистрации — на форму входа с подставленным email
    flash_set('success', 'Аккаунт создан. Войдите, используя email и пароль.');
    flash_set('login_email', $result['data']['email']);
    redirect('/login');
}

function login_form(): void
{
    if (current_user()) {
        redirect('/profile');
    }
    render('login', [
        'pageTitle' => 'Вход',
        'old'       => ['email' => (string) (flash_get('login_email') ?? '')],
        'errors'    => [],
        'success'   => flash_get('success'),
        'notice'    => flash_get('notice'),
    ]);
}

function login_submit(): void
{
    $data = normalize_login($_POST);
    $view = fn(array $errors, int $status) => render('login', [
        'pageTitle' => 'Вход',
        'old'       => ['email' => $data['email']],
        'errors'    => $errors,
        'success'   => null,
        'notice'    => null,
    ], $status);

    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $view(['form' => 'Срок действия формы истёк. Попробуйте ещё раз.'], 400);
        return;
    }

    $lock = login_lock_left();
    if ($lock > 0) {
        $view(['form' => "Слишком много неудачных попыток. Повторите через $lock сек."], 429);
        return;
    }

    $errors = validate_login($data);
    if ($errors) {
        $view($errors, 422);
        return;
    }

    $user = attempt_login($data['email'], $data['password']);
    if ($user === null) {
        register_login_fail();
        // Одно сообщение для обоих случаев: не раскрываем, какой email зарегистрирован
        $view(['form' => 'Неверный email или пароль.'], 401);
        return;
    }

    login_user($user);
    flash_set('success', 'Вы вошли в аккаунт.');
    redirect('/profile');
}

function logout(): void
{
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        redirect('/profile');
    }
    logout_user();
    flash_set('success', 'Вы вышли из аккаунта.');
    redirect('/login');
}

function profile(): void
{
    $user = require_login();
    render('profile', [
        'pageTitle' => 'Личный кабинет',
        'user'      => $user,
        'success'   => flash_get('success'),
    ]);
}

/**
 * Форма редактирования профиля. Чей профиль правится, определяет только сессия:
 * в форме нет поля с идентификатором, а если его подсунуть — сервер его не читает.
 */
function profile_edit_form(): void
{
    $user = require_login();
    render('profile_edit', [
        'pageTitle' => 'Редактирование профиля',
        'old'       => ['name' => $user['name'], 'bio' => $user['bio'], 'skills' => $user['skills']],
        'errors'    => [],
    ]);
}

function profile_edit_submit(): void
{
    $user = require_login();
    $data = normalize_profile($_POST);
    $view = fn(array $errors, int $status) => render('profile_edit', [
        'pageTitle' => 'Редактирование профиля',
        'old'       => $data,
        'errors'    => $errors,
    ], $status);

    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $view(['form' => 'Срок действия формы истёк. Отправьте форму ещё раз.'], 400);
        return;
    }

    $errors = validate_profile($data);
    if ($errors) {
        $view($errors, 422);
        return;
    }

    // id — только из сессии (current_user() читает $_SESSION['user_id'])
    update_user_profile((int) $user['id'], $data['name'], $data['bio'], $data['skills']);
    flash_set('success', 'Профиль обновлён.');
    redirect('/profile'); // Post/Redirect/Get: после F5 форма не отправляется повторно
}
