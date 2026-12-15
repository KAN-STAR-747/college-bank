<?php
declare(strict_types=1);

// Корректный вывод кириллицы в консоли Windows
if (PHP_OS_FAMILY === 'Windows' && function_exists('sapi_windows_cp_set')) {
    sapi_windows_cp_set(65001);
}

/**
 * Автотесты регистрации и входа. Запуск из корня проекта:
 *     php tests/run_tests.php
 * Работают на отдельной временной базе — основная data/app.sqlite не затрагивается.
 */

$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'college_bank_test_' . getmypid() . '.sqlite';
@unlink($tmpDb);
putenv('APP_DB=' . $tmpDb);

require dirname(__DIR__) . '/src/bootstrap.php';

$passed = 0;
$failed = 0;

function check(string $title, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [OK]   $title" . PHP_EOL;
    } else {
        $failed++;
        echo "  [FAIL] $title" . PHP_EOL;
    }
}

$valid = [
    'name'             => 'Иван Петров',
    'email'            => 'ivanov@mail.ru',
    'password'         => 'secret123',
    'password_confirm' => 'secret123',
];

echo PHP_EOL . 'Тестирование «Колледж.Банк»: регистрация, вход, личный кабинет' . PHP_EOL . str_repeat('=', 48) . PHP_EOL;

echo PHP_EOL . 'Т1. Успешная регистрация' . PHP_EOL;
$r = register_user($valid);
check('пользователь создан', $r['ok'] === true && $r['user_id'] > 0);
$row = db()->query('SELECT * FROM users WHERE id = ' . (int) $r['user_id'])->fetch();
check('имя и email сохранены', $row['name'] === 'Иван Петров' && $row['email'] === 'ivanov@mail.ru');
check('дата регистрации заполнена', !empty($row['created_at']));

echo PHP_EOL . 'Т2. Пароль хранится в хешированном виде' . PHP_EOL;
check('в БД нет пароля в открытом виде', $row['password_hash'] !== 'secret123' && !str_contains($row['password_hash'], 'secret123'));
check('хеш bcrypt ($2y$...)', str_starts_with($row['password_hash'], '$2y$'));
check('password_verify() принимает верный пароль', password_verify('secret123', $row['password_hash']));
check('password_verify() отклоняет неверный пароль', !password_verify('secret124', $row['password_hash']));

echo PHP_EOL . 'Т3. Дубликат email' . PHP_EOL;
$r = register_user($valid);
check('повторная регистрация отклонена', $r['ok'] === false && isset($r['errors']['email']));
$r = register_user(['email' => '  IVANOV@Mail.RU '] + $valid);
check('тот же email в другом регистре и с пробелами отклонён', $r['ok'] === false && isset($r['errors']['email']));
check('в таблице одна запись', (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 1);

echo PHP_EOL . 'Т4. Пустые поля' . PHP_EOL;
$r = register_user([]);
check('ошибка по каждому из 4 полей', count($r['errors']) === 4);
$r = register_user(['name' => '    ', 'email' => '   '] + $valid);
check('имя и email из одних пробелов считаются пустыми', isset($r['errors']['name'], $r['errors']['email']));

echo PHP_EOL . 'Т5. Формат данных' . PHP_EOL;
$r = register_user(['email' => 'ivanov@'] + $valid);
check('некорректный email отклонён', isset($r['errors']['email']));
$r = register_user(['password' => 'abc1', 'password_confirm' => 'abc1'] + $valid);
check('пароль короче 8 символов отклонён', isset($r['errors']['password']));
$r = register_user(['password' => 'password', 'password_confirm' => 'password'] + $valid);
check('пароль без цифр отклонён', isset($r['errors']['password']));
$r = register_user(['password_confirm' => 'secret999'] + $valid);
check('несовпадающие пароли отклонены', isset($r['errors']['password_confirm']));
$r = register_user(['name' => 'И'] + $valid);
check('имя из 1 символа отклонено', isset($r['errors']['name']));
$r = register_user(['name' => 'Иван123'] + $valid);
check('имя с цифрами отклонено', isset($r['errors']['name']));

echo PHP_EOL . 'Т6. Защита от XSS и SQL-инъекций' . PHP_EOL;
$r = register_user(['name' => '<script>alert(1)</script>', 'email' => 'xss@mail.ru'] + $valid);
check('имя с HTML-тегами отклонено', isset($r['errors']['name']));
check('e() экранирует теги при выводе', e('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;');
$r = register_user(['email' => "' OR 1=1 --"] + $valid);
check('email с SQL-инъекцией отклонён', isset($r['errors']['email']));
$sqlName = "Robert'); DROP TABLE users; --";
check('SQL в поиске по email не выполняется', find_user_by_email($sqlName) === null);
check('таблица users на месте', (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 1);

echo PHP_EOL . 'Т7. Вход (авторизация)' . PHP_EOL;
$u = attempt_login('ivanov@mail.ru', 'secret123');
check('верный email и пароль — вход выполнен', $u !== null && $u['email'] === 'ivanov@mail.ru');
check('хеш пароля не возвращается из функции входа', $u !== null && !isset($u['password_hash']));
$d = normalize_login(['email' => '  IVANOV@Mail.ru ', 'password' => 'secret123']);
check('email в другом регистре и с пробелами — вход выполнен', attempt_login($d['email'], $d['password']) !== null);
check('неверный пароль — вход отклонён', attempt_login('ivanov@mail.ru', 'secret124') === null);
check('незарегистрированный email — вход отклонён', attempt_login('nobody@mail.ru', 'secret123') === null);
check('пустые поля входа — 2 ошибки', count(validate_login(normalize_login([]))) === 2);
check('SQL-инъекция в email при входе не срабатывает', attempt_login("' OR '1'='1", "' OR '1'='1") === null);

echo PHP_EOL . 'Т8. Редактирование профиля' . PHP_EOL;
$me = (int) $row['id'];
$other = register_user(['name' => 'Анна Сидорова', 'email' => 'anna@mail.ru'] + $valid)['user_id'];
$d = normalize_profile(['name' => '  Иван   Петров-Сидоров ', 'bio' => "Студент 4 курса.\r\nЛюблю базы данных.", 'skills' => ' SQL,  Python ,PHP ']);
check('лишние пробелы в имени и навыках удалены', $d['name'] === 'Иван Петров-Сидоров' && $d['skills'] === 'SQL, Python ,PHP');
check('корректные данные проходят проверку', validate_profile($d) === []);
update_user_profile($me, $d['name'], $d['bio'], $d['skills']);
$u = find_user_by_id($me);
check('имя, «о себе» и навыки сохранены', $u['name'] === 'Иван Петров-Сидоров' && str_contains($u['bio'], 'базы данных') && $u['skills'] === 'SQL, Python ,PHP');
check('навыки разбиваются на список из 3 элементов', skills_list($u['skills']) === ['SQL', 'Python', 'PHP']);
check('email и пароль при правке профиля не изменились', $u['email'] === 'ivanov@mail.ru' && password_verify('secret123', db()->query("SELECT password_hash FROM users WHERE id = $me")->fetchColumn()));
check('профиль другого пользователя не затронут', find_user_by_id((int) $other)['name'] === 'Анна Сидорова' && find_user_by_id((int) $other)['bio'] === '');

echo PHP_EOL . 'Т9. Проверка данных профиля' . PHP_EOL;
check('пустое имя отклонено', isset(validate_profile(normalize_profile(['name' => '   ']))['name']));
check('имя из одного символа отклонено', isset(validate_profile(['name' => 'И'] + $d)['name']));
check('имя с цифрами и тегами отклонено', isset(validate_profile(['name' => '<b>Иван1</b>'] + $d)['name']));
check('«о себе» длиннее 500 символов отклонено', isset(validate_profile(['bio' => str_repeat('а', 501)] + $d)['bio']));
check('навыки длиннее 200 символов отклонены', isset(validate_profile(['skills' => str_repeat('а', 201)] + $d)['skills']));
check('«о себе» и навыки можно оставить пустыми', validate_profile(['bio' => '', 'skills' => ''] + $d) === []);
check('лишнее поле user_id в форме игнорируется', array_keys(normalize_profile(['name' => 'Иван', 'user_id' => '2'])) === ['name', 'bio', 'skills']);

echo PHP_EOL . 'Т10. XSS и SQL-инъекции в профиле' . PHP_EOL;
$xss = '<script>alert(1)</script>';
update_user_profile($me, 'Иван Петров', $xss, $xss);
check('тег <script> в «о себе» сохраняется как обычный текст', find_user_by_id($me)['bio'] === $xss);
check('при выводе e() превращает теги в безопасный текст', e(find_user_by_id($me)['bio']) === '&lt;script&gt;alert(1)&lt;/script&gt;');
$sql = "x'); UPDATE users SET name='HACK' WHERE ('1'='1";
update_user_profile($me, 'Иван Петров', $sql, '');
check('SQL в поле «о себе» сохранён как текст', find_user_by_id($me)['bio'] === $sql);
check('чужие записи не изменились', find_user_by_id((int) $other)['name'] === 'Анна Сидорова');

echo PHP_EOL . 'Т11. Миграция старой схемы предложений' . PHP_EOL;
$legacy = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$legacy->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, title TEXT NOT NULL)');
$legacy->exec('PRAGMA foreign_keys = ON');
$legacy->exec("INSERT INTO offers (id, title) VALUES (7, 'Старая публикация')");
migrate_columns($legacy, 'offers', [
    'type' => "TEXT NOT NULL DEFAULT 'help'",
    'created_at' => "TEXT NOT NULL DEFAULT ''",
    'updated_at' => "TEXT NOT NULL DEFAULT ''",
]);
$legacy->exec("UPDATE offers SET created_at = datetime('now', 'localtime') WHERE created_at = ''");
$legacy->exec("UPDATE offers SET updated_at = datetime('now', 'localtime') WHERE updated_at = ''");
$migrated = $legacy->query('SELECT type, created_at, updated_at, title FROM offers WHERE id = 7')->fetch();
check('старые публикации получают тип и даты без потери текста',
    $migrated['type'] === 'help' && $migrated['created_at'] !== '' && $migrated['updated_at'] !== '' && $migrated['title'] === 'Старая публикация');
$legacy->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$legacy->exec("INSERT INTO users (id, name) VALUES (1, 'Автор'), (2, 'Отправитель')");
$legacy->exec('ALTER TABLE offers ADD COLUMN user_id INTEGER NOT NULL DEFAULT 1');
$legacy->exec(
    "CREATE TABLE requests (
        id INTEGER PRIMARY KEY AUTOINCREMENT, offer_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
        message TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'new'
            CHECK (status IN ('new', 'accepted', 'rejected')),
        created_at TEXT NOT NULL DEFAULT '2025-01-01 10:00:00'
    )"
);
$legacy->exec("INSERT INTO requests (id, offer_id, user_id, message, status) VALUES (4, 7, 2, 'Нужна помощь', 'new')");
migrate_requests($legacy);
$migratedRequest = $legacy->query('SELECT sender_id, receiver_id, message, status, updated_at FROM requests WHERE id = 4')->fetch();
check('старые заявки переносятся с отправителем, автором и статусом pending',
    (int) $migratedRequest['sender_id'] === 2 && (int) $migratedRequest['receiver_id'] === 1
    && $migratedRequest['message'] === 'Нужна помощь' && $migratedRequest['status'] === 'pending'
    && $migratedRequest['updated_at'] !== '');

echo PHP_EOL . 'Т12. Граничные значения публикаций и заявок' . PHP_EOL;
$minimumOffer = normalize_offer([
    'title' => str_repeat('а', OFFER_TITLE_MIN),
    'description' => str_repeat('т', OFFER_DESCRIPTION_MIN),
    'category_id' => '2', 'type' => 'help', 'status' => 'active',
]);
$maximumOffer = normalize_offer([
    'title' => str_repeat('а', OFFER_TITLE_MAX),
    'description' => str_repeat('т', OFFER_DESCRIPTION_MAX),
    'category_id' => '2', 'type' => 'help', 'status' => 'active',
]);
check('минимально допустимые длины публикации принимаются', validate_offer($minimumOffer) === []);
check('максимально допустимые длины публикации принимаются', validate_offer($maximumOffer) === []);
check('заголовок и описание длиннее максимума отклоняются',
    isset(validate_offer(['title' => str_repeat('а', OFFER_TITLE_MAX + 1)] + $minimumOffer)['title'])
    && isset(validate_offer(['description' => str_repeat('т', OFFER_DESCRIPTION_MAX + 1)] + $minimumOffer)['description']));
check('длина сообщения заявки на границах принимается',
    validate_request_message(str_repeat('т', REQUEST_MESSAGE_MIN)) === []
    && validate_request_message(str_repeat('т', REQUEST_MESSAGE_MAX)) === []);
check('сообщение заявки за пределами длины отклоняется',
    isset(validate_request_message(str_repeat('т', REQUEST_MESSAGE_MIN - 1))['message'])
    && isset(validate_request_message(str_repeat('т', REQUEST_MESSAGE_MAX + 1))['message']));

echo PHP_EOL . 'Т13. Индексирование каталога' . PHP_EOL;
$offerIndexes = array_column(db()->query('PRAGMA index_list(offers)')->fetchAll(), 'name');
check('индекс статуса публикации создан', in_array('idx_offers_status', $offerIndexes, true));
$queryPlan = db()->query("EXPLAIN QUERY PLAN SELECT id FROM offers WHERE status = 'active'")->fetchAll();
check('SQLite возвращает план выполнения фильтра по статусу', $queryPlan !== []);

echo PHP_EOL . 'Т14. Модель каталога MVC' . PHP_EOL;
$catalogDb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$catalogDb->exec((string) file_get_contents(BASE_DIR . '/database/schema.sql'));
$catalogDb->exec("INSERT INTO users (id, name, email, password_hash) VALUES (1, 'Анна Сидорова', 'anna@example.test', 'test')");
$catalogDb->exec("INSERT INTO offers (user_id, category_id, type, title, description, status) VALUES
    (1, 2, 'help', 'Первая публикация', 'Описание первой публикации', 'active'),
    (1, 2, 'help', 'Вторая публикация', 'Описание второй публикации', 'active'),
    (1, 2, 'help', 'Скрытая публикация', 'Описание скрытой публикации', 'hidden')");
$catalog = new OfferModel($catalogDb);
check('модель получает категории из переданного PDO', count($catalog->categories()) > 0);
check('модель считает только активные публикации', $catalog->countActive(null, '', '') === 2);
check('модель ищет по автору и ограничивает страницу',
    count($catalog->getActive(2, 'Анна', 'help', 'title', 'asc', 1, 1)) === 1
    && $catalog->countActive(2, 'Анна', 'help') === 2);
check('модель не принимает SQL в параметре сортировки',
    count($catalog->getActive(null, '', '', 'title DESC; DROP TABLE offers', 'asc', 1, 10)) === 2);

echo PHP_EOL . str_repeat('=', 48) . PHP_EOL;
echo "Итого: пройдено $passed, не пройдено $failed" . PHP_EOL;

@unlink($tmpDb);
exit($failed === 0 ? 0 : 1);
