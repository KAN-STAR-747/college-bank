<?php
declare(strict_types=1);

// Корректный вывод кириллицы в консоли Windows
if (PHP_OS_FAMILY === 'Windows' && function_exists('sapi_windows_cp_set')) {
    sapi_windows_cp_set(65001);
}

/**
 * HTTP-тесты личного кабинета: настоящие запросы к серверу (сессия, CSRF, чужой id, XSS).
 * Сам запускает встроенный сервер PHP на порту 8099 с временной базой.
 *     php tests/http_tests.php
 */

$root = dirname(__DIR__);
$port = 8099;
$base = "http://127.0.0.1:$port";
$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'college_bank_http_' . getmypid() . '.sqlite';
@unlink($tmpDb);

$proc = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root . '/public'],
    [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']],
    $pipes,
    $root,
    ['APP_DB' => $tmpDb] + getenv() + ['SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows']
);
register_shutdown_function(function () use ($proc, $tmpDb) {
    proc_terminate($proc);
    usleep(300000);
    @unlink($tmpDb);
});
for ($i = 0; $i < 50; $i++) {
    if (@fsockopen('127.0.0.1', $port)) {
        break;
    }
    usleep(100000);
}

/** Мини-клиент с cookie: один объект — один браузер. */
final class Client
{
    private array $cookies = [];
    public int $status = 0;
    public string $body = '';
    public string $location = '';

    public function __construct(private string $base) {}

    public function request(string $method, string $path, array $data = []): self
    {
        $headers = "Content-Type: application/x-www-form-urlencoded\r\n";
        if ($this->cookies) {
            $headers .= 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies)) . "\r\n";
        }
        $ctx = stream_context_create(['http' => [
            'method' => $method, 'header' => $headers, 'content' => http_build_query($data),
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10,
        ]]);
        $this->body = (string) @file_get_contents($this->base . $path, false, $ctx);
        $this->status = 0;
        $this->location = '';
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m)) {
                $this->status = (int) $m[1];
            } elseif (stripos($line, 'Set-Cookie:') === 0 && preg_match('/Set-Cookie:\s*([^=]+)=([^;]*)/i', $line, $m)) {
                $this->cookies[$m[1]] = $m[2];
            } elseif (stripos($line, 'Location:') === 0) {
                $this->location = trim(substr($line, 9));
            }
        }
        return $this;
    }

    public function get(string $path): self { return $this->request('GET', $path); }
    public function post(string $path, array $data = []): self { return $this->request('POST', $path, $data); }

    public function token(string $path = '/login'): string
    {
        $this->get($path);
        return preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $this->body, $m) ? $m[1] : '';
    }

    public function has(string $text): bool { return str_contains($this->body, $text); }
}

$passed = 0;
$failed = 0;
function check(string $title, bool $condition): void
{
    global $passed, $failed;
    $condition ? $passed++ : $failed++;
    echo '  [' . ($condition ? 'OK  ' : 'FAIL') . "] $title" . PHP_EOL;
}

function register_and_login(Client $c, string $name, string $email): void
{
    $c->post('/register', ['csrf_token' => $c->token('/register'), 'name' => $name, 'email' => $email,
        'password' => 'secret123', 'password_confirm' => 'secret123']);
    $c->post('/login', ['csrf_token' => $c->token('/login'), 'email' => $email, 'password' => 'secret123']);
}

echo PHP_EOL . 'HTTP-тесты личного кабинета «Колледж.Банк»' . PHP_EOL . str_repeat('=', 48) . PHP_EOL;

echo PHP_EOL . 'Без сессии' . PHP_EOL;
$guest = new Client($base);
check('GET /profile без входа — перенаправление на /login', $guest->get('/profile')->status === 303 && $guest->location === '/login');
check('GET /profile/edit без входа — перенаправление на /login', $guest->get('/profile/edit')->status === 303 && $guest->location === '/login');
check('POST /profile/edit без входа — перенаправление, данные не сохранены', $guest->post('/profile/edit', ['name' => 'Хакер'])->location === '/login');

echo PHP_EOL . 'Два пользователя' . PHP_EOL;
$ivan = new Client($base);
register_and_login($ivan, 'Иван Петров', 'ivanov@mail.ru');
$anna = new Client($base);
register_and_login($anna, 'Анна Сидорова', 'anna@mail.ru');
check('кабинет открывается после входа (200)', $ivan->get('/profile')->status === 200);
check('форма редактирования содержит текущее имя', $ivan->get('/profile/edit')->has('value="Иван Петров"'));
check('в форме нет поля с идентификатором пользователя', !$ivan->has('name="user_id"') && !$ivan->has('name="id"'));

echo PHP_EOL . 'Сохранение' . PHP_EOL;
$tok = $ivan->token('/profile/edit');
check('форма без CSRF-токена — 400', $ivan->post('/profile/edit', ['name' => 'Иван Петров', 'bio' => 'x', 'skills' => 'y'])->status === 400);
check('пустое имя — 422, ошибка у поля', $ivan->post('/profile/edit', ['csrf_token' => $tok, 'name' => '', 'bio' => 'О себе', 'skills' => 'SQL'])->status === 422 && $ivan->has('Введите имя.'));
check('при ошибке введённый текст «о себе» сохранился в форме', $ivan->has('О себе</textarea>'));
$ivan->post('/profile/edit', ['csrf_token' => $tok, 'name' => 'Иван Петров', 'bio' => 'Студент 4 курса.', 'skills' => 'SQL, Python, PHP']);
check('успешное сохранение — 303 на /profile', $ivan->status === 303 && $ivan->location === '/profile');
$ivan->get('/profile');
check('кабинет показывает «Профиль обновлён» и новые данные', $ivan->has('Профиль обновлён.') && $ivan->has('Студент 4 курса.') && $ivan->has('>Python<'));
check('после повторной загрузки (F5) данные остались, сообщение исчезло', $ivan->get('/profile')->has('Студент 4 курса.') && !$ivan->has('Профиль обновлён.'));

echo PHP_EOL . 'Чужой id' . PHP_EOL;
$tok = $ivan->token('/profile/edit');
$ivan->post('/profile/edit', ['csrf_token' => $tok, 'user_id' => 2, 'id' => 2, 'name' => 'Иван Петров', 'bio' => 'Правка с подменой id', 'skills' => 'SQL']);
check('запрос с user_id=2 принят как правка своего профиля (303)', $ivan->status === 303);
check('профиль Ивана изменился', $ivan->get('/profile')->has('Правка с подменой id'));
check('профиль Анны не изменился', !$anna->get('/profile')->has('Правка с подменой id') && $anna->has('Анна Сидорова'));

echo PHP_EOL . 'XSS' . PHP_EOL;
$tok = $ivan->token('/profile/edit');
$ivan->post('/profile/edit', ['csrf_token' => $tok, 'name' => 'Иван Петров', 'bio' => '<script>alert(1)</script>', 'skills' => '<b>жирный</b>, SQL']);
$ivan->get('/profile');
check('<script> в «о себе» выведен как текст', $ivan->has('&lt;script&gt;alert(1)&lt;/script&gt;') && !$ivan->has('<script>alert'));
check('теги в навыках экранированы', $ivan->has('&lt;b&gt;жирный&lt;/b&gt;'));

echo PHP_EOL . 'CRUD предложений' . PHP_EOL;
check('каталог доступен без входа', $guest->get('/offers')->status === 200 && $guest->has('Предложения помощи'));
check('форма создания без входа перенаправляет на вход', $guest->get('/offers/new')->status === 303 && $guest->location === '/login');
$guestToken = $guest->token('/login');
$guest->post('/offers/create', ['csrf_token' => $guestToken, 'title' => 'Попытка без входа']);
check('POST создания без входа перенаправляет на вход', $guest->status === 303 && $guest->location === '/login');
$ivan->get('/offers/new');
check('форма создания открывается после входа', $ivan->status === 200 && $ivan->has('Новое предложение помощи'));
$invalidToken = $ivan->token('/offers/new');
$ivan->post('/offers/create', ['title' => 'Помогу разобраться с SQL']);
check('создание без CSRF-токена отклоняется', $ivan->status === 400);
$auditDb = new PDO('sqlite:' . $tmpDb, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$auditDb->exec("CREATE TRIGGER audit_test_offer_error BEFORE INSERT ON offers BEGIN SELECT RAISE(FAIL, 'SECRET SQL DETAIL'); END");
$ivan->post('/offers/create', [
    'csrf_token' => $invalidToken,
    'title' => 'Проверка общей ошибки',
    'description' => 'Описание для проверки безопасной страницы серверной ошибки.',
    'category_id' => '2', 'type' => 'help', 'status' => 'active',
]);
$auditDb->exec('DROP TRIGGER audit_test_offer_error');
$auditDb = null;
check('серверная ошибка показывает нейтральное сообщение без SQL-деталей',
    $ivan->status === 500 && $ivan->has('Произошла ошибка.') && !$ivan->has('SECRET SQL DETAIL') && !$ivan->has('SQLSTATE'));
$ivan->post('/offers/create', ['csrf_token' => $invalidToken, 'title' => 'Нет', 'description' => 'Коротко', 'category_id' => '999']);
check('невалидные поля публикации отклоняются с 422', $ivan->status === 422 && $ivan->has('Заголовок должен содержать'));
$ivan->post('/offers/create', [
    'csrf_token' => $invalidToken,
    'title' => 'Корректный заголовок',
    'description' => 'Достаточно длинное описание предложения для проверки данных.',
    'category_id' => '2',
    'type' => "help' OR 1=1 --",
]);
check('неизвестный тип публикации отклоняется', $ivan->status === 422 && $ivan->has('Выберите тип публикации'));
$ivan->post('/offers/create', [
    'csrf_token' => $invalidToken,
    'title' => 'Помогу разобраться с SQL',
    'description' => 'Объясню основы SQL. <script>alert(1)</script> Помогу выполнить задания по базам данных.',
    'category_id' => '2',
    'type' => 'help',
    'status' => 'active',
]);
$offerLocation = $ivan->location;
$offerId = (int) basename($offerLocation);
check('предложение создано и открыта его карточка', $ivan->status === 303 && preg_match('#^/offers/\d+$#', $offerLocation) === 1 && $ivan->get($offerLocation)->has('Помогу разобраться с SQL'));
check('HTML в публикации показывается как текст', $ivan->has('&lt;script&gt;alert(1)&lt;/script&gt;') && !$ivan->has('<script>alert(1)'));
check('активная публикация видна в общем каталоге', $guest->get('/offers?q=SQL')->has('Помогу разобраться с SQL'));
check('фильтр по предмету показывает предложение', $guest->get('/offers?category_id=2')->has('Помогу разобраться с SQL'));

$anna->get('/offers/new');
$annaToken = $anna->token('/offers/new');
$anna->post('/offers/create', [
    'csrf_token' => $annaToken,
    'title' => 'Алгебра помощь',
    'description' => 'Могу объяснить алгебраические задачи и основные формулы.',
    'category_id' => '4',
    'type' => 'request',
    'status' => 'active',
]);
$secondOfferLocation = $anna->location;
$secondOfferId = (int) basename($secondOfferLocation);
check('поиск находит совпадение в описании', $guest->get('/offers?q=' . rawurlencode('алгебраические'))->has('Алгебра помощь'));
$authorSearch = $guest->get('/offers?q=' . rawurlencode('Анна'));
check('поиск находит публикацию по имени автора', $authorSearch->has('Алгебра помощь') && !$authorSearch->has('Помогу разобраться с SQL'));
check('SQL-инъекция в поиске трактуется как обычный текст', !$guest->get('/offers?q=' . rawurlencode("' OR 1=1 --"))->has('Алгебра помощь'));
check('фильтр по типу ограничивает каталог', $guest->get('/offers?type=request')->has('Алгебра помощь') && !$guest->has('Помогу разобраться с SQL'));
check('поиск и несколько фильтров объединяются через AND', $guest->get('/offers?q=SQL&type=help&category_id=2')->has('Помогу разобраться с SQL') && !$guest->has('Алгебра помощь'));
$guest->get('/offers?sort=title&dir=asc');
$titleAscBody = $guest->body;
check('сортировка по заголовку по возрастанию', strpos($titleAscBody, 'href="' . $secondOfferLocation . '"') < strpos($titleAscBody, 'href="' . $offerLocation . '"'));
$guest->get('/offers?sort=title&dir=desc');
$titleDescBody = $guest->body;
check('сортировка по заголовку по убыванию', strpos($titleDescBody, 'href="' . $offerLocation . '"') < strpos($titleDescBody, 'href="' . $secondOfferLocation . '"'));
$guest->get('/offers?sort=created_at&dir=asc');
$dateAscBody = $guest->body;
check('сортировка по дате по возрастанию', strpos($dateAscBody, 'href="' . $offerLocation . '"') < strpos($dateAscBody, 'href="' . $secondOfferLocation . '"'));
$guest->get('/offers?sort=created_at&dir=desc');
$dateDescBody = $guest->body;
check('сортировка по дате по убыванию', strpos($dateDescBody, 'href="' . $secondOfferLocation . '"') < strpos($dateDescBody, 'href="' . $offerLocation . '"'));
check('сброс условий возвращает ссылку на полный каталог', $guest->get('/offers?sort=title&dir=asc')->has('href="/offers">Сбросить'));
check('недопустимый столбец сортировки заменяется безопасным вариантом', $guest->get('/offers?sort=title%20DESC')->status === 200 && $guest->has('value="created_at" selected'));

echo PHP_EOL . 'Пагинация каталога' . PHP_EOL;
$anna->get('/offers/new');
$paginationToken = $anna->token('/offers/new');
$paginationCreated = true;
for ($i = 1; $i <= 12; $i++) {
    $anna->post('/offers/create', [
        'csrf_token' => $paginationToken,
        'title' => sprintf('Дополнительное предложение %02d', $i),
        'description' => 'Описание дополнительного предложения для проверки страниц каталога.',
        'category_id' => '1',
        'type' => 'help',
        'status' => 'active',
    ]);
    $paginationCreated = $paginationCreated && $anna->status === 303;
}
check('добавлены тестовые публикации для нескольких страниц', $paginationCreated);
$catalogQuery = '/offers?type=help&category_id=1&sort=title&dir=asc&q=' . rawurlencode('Дополнительное');
$guest->get($catalogQuery);
check('первая страница содержит не более 10 карточек и показывает счётчик',
    substr_count($guest->body, 'class="card offer-card"') === 10 && $guest->has('Страница 1 из 2'));
check('ссылка вперёд сохраняет фильтры и страницу', $guest->has('page=2') && $guest->has('category_id=1') && $guest->has('type=help'));
$guest->get($catalogQuery . '&page=2');
check('вторая страница показывает оставшиеся результаты',
    substr_count($guest->body, 'class="card offer-card"') === 2 && $guest->has('Страница 2 из 2'));
check('ссылка сброса с пагинации ведёт на полный каталог', $guest->has('href="/offers">Сбросить'));
$guest->get($catalogQuery . '&page=999');
check('номер страницы выше последней ограничивается последней страницей', $guest->has('Страница 2 из 2'));
$guest->get($catalogQuery . '&page=0');
check('неверный номер страницы заменяется первой страницей', $guest->has('Страница 1 из 2'));

echo PHP_EOL . 'Заявки и статусы' . PHP_EOL;
check('список заявок без входа перенаправляет на вход', $guest->get('/requests')->status === 303 && $guest->location === '/login');
$ivan->get($secondOfferLocation);
$requestToken = $ivan->token($secondOfferLocation);
$ivan->post($secondOfferLocation . '/requests', ['message' => 'Хочу откликнуться']);
check('отправка заявки без CSRF-токена отклоняется', $ivan->status === 400);
$ivan->post($secondOfferLocation . '/requests', ['csrf_token' => $requestToken, 'message' => '']);
check('пустое сообщение отклоняется', $ivan->status === 422 && $ivan->has('Напишите сообщение автору'));
$ivan->post($secondOfferLocation . '/requests', [
    'csrf_token' => $requestToken,
    'message' => 'Могу помочь с этой темой. <script>alert(1)</script>',
    'sender_id' => '2',
    'receiver_id' => '1',
]);
check('заявка отправлена и пользователь перешёл к списку', $ivan->status === 303 && $ivan->location === '/requests');
$ivan->get('/requests');
check('исходящая заявка видна отправителю', $ivan->has('Исходящие') && $ivan->has('Заявка отправлена автору публикации.'));
check('сообщение заявки экранировано от XSS', $ivan->has('&lt;script&gt;alert(1)&lt;/script&gt;') && !$ivan->has('<script>alert(1)'));
$anna->get('/requests');
check('заявка приходит автору публикации, а не адресу из формы', $anna->has('Входящие') && $anna->has('Алгебра помощь') && $anna->has('Иван Петров'));
preg_match('#action="/requests/(\d+)/accept"#', $anna->body, $requestMatch);
$firstRequestId = (int) ($requestMatch[1] ?? 0);
$ivan->get('/requests');
$ivan->post('/requests/' . $firstRequestId . '/accept', ['csrf_token' => $ivan->token('/requests')]);
check('отправитель не может принять свою исходящую заявку', $ivan->status === 403);
$anna->post('/requests/' . $firstRequestId . '/accept');
check('смена статуса без CSRF-токена отклоняется', $anna->status === 400);
$anna->post('/requests/' . $firstRequestId . '/accept', ['csrf_token' => $anna->token('/requests')]);
check('получатель может принять ожидающую заявку', $anna->status === 303 && $anna->location === '/requests');
$anna->get('/requests');
check('принятая заявка имеет статус accepted', $anna->has('Принята'));
$anna->post('/requests/' . $firstRequestId . '/reject', ['csrf_token' => $anna->token('/requests')]);
check('повторно изменить уже принятую заявку нельзя', $anna->status === 409);

$anna->get($offerLocation);
$annaToken = $anna->token($offerLocation);
$anna->post($offerLocation . '/requests', [
    'csrf_token' => $annaToken,
    'message' => 'Хочу обсудить помощь по SQL.',
]);
preg_match('#action="/requests/(\d+)/reject"#', $ivan->get('/requests')->body, $rejectMatch);
$secondRequestId = (int) ($rejectMatch[1] ?? 0);
$anna->post('/requests/' . $secondRequestId . '/accept', ['csrf_token' => $anna->token('/requests')]);
check('отправитель не может принять собственную заявку', $anna->status === 403);
$ivan->post('/requests/' . $secondRequestId . '/reject', ['csrf_token' => $ivan->token('/requests')]);
check('владелец публикации может отклонить заявку', $ivan->status === 303);
$ivan->get('/requests');
check('отклонённая заявка имеет статус rejected', $ivan->has('Отклонена'));
$anna->post('/requests/' . $secondRequestId . '/cancel', ['csrf_token' => $anna->token('/requests')]);
check('отклонённую заявку нельзя отменить повторно', $anna->status === 409);

$sergey = new Client($base);
register_and_login($sergey, 'Сергей Тестов', 'sergey@mail.ru');
$sergey->get($offerLocation);
$sergeyToken = $sergey->token($offerLocation);
$sergey->post($offerLocation . '/requests', ['csrf_token' => $sergeyToken, 'message' => 'Прошу помочь разобраться с SQL.']);
preg_match('#action="/requests/(\d+)/cancel"#', $sergey->get('/requests')->body, $cancelMatch);
$thirdRequestId = (int) ($cancelMatch[1] ?? 0);
$ivan->post('/requests/' . $thirdRequestId . '/cancel', ['csrf_token' => $ivan->token('/requests')]);
check('получатель не может отменить чужую исходящую заявку', $ivan->status === 403);
$sergey->post('/requests/' . $thirdRequestId . '/cancel', ['csrf_token' => $sergey->token('/requests')]);
check('отправитель может отменить ожидающую заявку', $sergey->status === 303);
$sergey->get('/requests');
check('отменённая заявка имеет статус cancelled', $sergey->has('Отменена отправителем'));
$ivan->post('/requests/' . $thirdRequestId . '/accept', ['csrf_token' => $ivan->token('/requests')]);
check('отменённую заявку нельзя принять', $ivan->status === 409);
$sergey->post($offerLocation . '/requests', ['csrf_token' => $sergeyToken, 'message' => 'Повторно отправляю заявку.']);
check('повторная заявка на ту же публикацию блокируется', $sergey->status === 303 && $sergey->location === $offerLocation);
$ivan->get('/offers/new');
$selfRequestToken = $ivan->token($offerLocation);
$ivan->post($offerLocation . '/requests', ['csrf_token' => $selfRequestToken, 'message' => 'Пробую откликнуться себе.']);
check('автор не может отправить заявку на свою публикацию', $ivan->status === 403);

check('мои публикации показываются только владельцу', $ivan->get('/offers/mine')->has('Помогу разобраться с SQL') && !$anna->get('/offers/mine')->has('Помогу разобраться с SQL'));

check('владелец может открыть редактирование', $ivan->get($offerLocation . '/edit')->status === 200);
$offerToken = $ivan->token($offerLocation . '/edit');
$ivan->post($offerLocation . '/edit', ['title' => 'Изменение без CSRF']);
check('редактирование без CSRF-токена отклоняется', $ivan->status === 400);
$ivan->post($offerLocation . '/edit', [
    'csrf_token' => $offerToken,
    'title' => 'Помогу освоить SQL',
    'description' => 'Объясню основы запросов и помогу выполнить практические задания по базам данных.',
    'category_id' => '2',
    'type' => 'help',
    'status' => 'hidden',
]);
check('владелец может изменить публикацию и скрыть её', $ivan->status === 303 && $ivan->get($offerLocation)->has('Помогу освоить SQL') && $ivan->has('Скрыто'));
check('скрытая публикация пропадает из общего каталога', !$guest->get('/offers')->has('Помогу освоить SQL'));
check('скрытая публикация недоступна другим пользователям', $guest->get($offerLocation)->status === 404);
check('чужое редактирование запрещено с кодом 403', $anna->get($offerLocation . '/edit')->status === 403);
$annaToken = $anna->token('/profile/edit');
$anna->post($offerLocation . '/edit', [
    'csrf_token' => $annaToken,
    'title' => 'Чужая правка',
    'description' => 'Попытка изменить публикацию другого пользователя.',
    'category_id' => '2',
    'type' => 'request',
    'status' => 'active',
]);
check('чужое изменение через POST запрещено', $anna->status === 403 && $ivan->get($offerLocation)->has('Помогу освоить SQL'));
check('чужое удаление запрещено', $anna->get($offerLocation . '/delete')->status === 403);
$anna->post($offerLocation . '/delete', ['csrf_token' => $annaToken]);
check('POST удаления чужой публикации запрещён', $anna->status === 403 && $ivan->get($offerLocation)->has('Помогу освоить SQL'));

$ivan->post($offerLocation . '/edit', [
    'csrf_token' => $ivan->token($offerLocation . '/edit'),
    'title' => 'Помогу освоить SQL',
    'description' => 'Объясню основы запросов и помогу выполнить практические задания по базам данных.',
    'category_id' => '2',
    'type' => 'help',
    'status' => 'active',
]);
check('перед удалением показывается подтверждение', $ivan->get($offerLocation . '/delete')->status === 200 && $ivan->has('Это действие нельзя отменить.'));
$ivan->post($offerLocation . '/delete');
check('удаление без CSRF-токена отклоняется', $ivan->status === 400);
$ivan->post($offerLocation . '/delete', ['csrf_token' => $ivan->token($offerLocation . '/delete')]);
check('владелец может удалить свою публикацию', $ivan->status === 303 && $ivan->location === '/offers/mine' && $ivan->get('/offers/mine')->has('Предложение удалено.'));
check('удалённая публикация отсутствует в базе приложения и карточке', $ivan->get($offerLocation)->status === 404 && !$ivan->get('/offers/mine')->has('Помогу освоить SQL'));

echo PHP_EOL . str_repeat('=', 48) . PHP_EOL;
echo "Итого: пройдено $passed, не пройдено $failed" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
