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

echo PHP_EOL . str_repeat('=', 48) . PHP_EOL;
echo "Итого: пройдено $passed, не пройдено $failed" . PHP_EOL;
exit($failed === 0 ? 0 : 1);