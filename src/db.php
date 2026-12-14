<?php
declare(strict_types=1);

/**
 * Подключение к SQLite через PDO.
 * Файл базы: data/app.sqlite (можно переопределить переменной окружения APP_DB — используется в тестах).
 * При первом подключении выполняется database/schema.sql.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = getenv('APP_DB') ?: BASE_DIR . '/data/app.sqlite';
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec((string) file_get_contents(BASE_DIR . '/database/schema.sql'));

    // Добавляем поля профиля и даты публикаций в старые базы без потери данных.
    migrate_columns($pdo, 'users', [
        'bio' => "TEXT NOT NULL DEFAULT ''",
        'skills' => "TEXT NOT NULL DEFAULT ''",
    ]);
    migrate_columns($pdo, 'offers', [
        'type' => "TEXT NOT NULL DEFAULT 'help'",
        'created_at' => "TEXT NOT NULL DEFAULT ''",
        'updated_at' => "TEXT NOT NULL DEFAULT ''",
    ]);
    $pdo->exec("UPDATE offers SET created_at = datetime('now', 'localtime') WHERE created_at = ''");
    $pdo->exec("UPDATE offers SET updated_at = datetime('now', 'localtime') WHERE updated_at = ''");

    migrate_requests($pdo);
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_requests_offer ON requests(offer_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_requests_sender ON requests(sender_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_requests_receiver ON requests(receiver_id)');

    return $pdo;
}

/** Добавляет отсутствующие столбцы старой версии схемы. Имена заданы только кодом. */
function migrate_columns(PDO $pdo, string $table, array $definitions): void
{
    $columns = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(), 'name');
    foreach ($definitions as $name => $definition) {
        if (!in_array($name, $columns, true)) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN $name $definition");
        }
    }
}

/** Переносит старые заявки user_id → sender/receiver и обновляет статусы. */
function migrate_requests(PDO $pdo): void
{
    $columns = array_column($pdo->query('PRAGMA table_info(requests)')->fetchAll(), 'name');
    if (in_array('sender_id', $columns, true) && in_array('receiver_id', $columns, true)
        && in_array('updated_at', $columns, true)) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $pdo->exec(
            "CREATE TABLE requests_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                offer_id INTEGER NOT NULL REFERENCES offers(id) ON DELETE CASCADE,
                sender_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                receiver_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                message TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending'
                    CHECK (status IN ('pending', 'accepted', 'rejected', 'cancelled')),
                created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
                UNIQUE (offer_id, sender_id),
                CHECK (sender_id <> receiver_id)
            )"
        );
        $pdo->exec(
            "INSERT OR IGNORE INTO requests_new (id, offer_id, sender_id, receiver_id, message, status, created_at, updated_at)
             SELECT r.id, r.offer_id, r.user_id, o.user_id, r.message,
                    CASE r.status WHEN 'new' THEN 'pending' ELSE r.status END,
                    COALESCE(NULLIF(r.created_at, ''), datetime('now', 'localtime')),
                    COALESCE(NULLIF(r.created_at, ''), datetime('now', 'localtime'))
             FROM requests r JOIN offers o ON o.id = r.offer_id ORDER BY r.id"
        );
        $pdo->exec('DROP TABLE requests');
        $pdo->exec('ALTER TABLE requests_new RENAME TO requests');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
