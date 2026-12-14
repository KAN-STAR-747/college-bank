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
