<?php
/**
 * Database access (PHP PDO, prepared statements only).
 */
declare(strict_types=1);

final class DB
{
    private static ?PDO $pdo = null;
    private static string $driver = 'mysql';

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $c = config('db');
        self::$driver = $c['driver'] ?? 'mysql';
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        if (self::$driver === 'sqlite') {
            // Used only by the automated test harness (tests/), never in XAMPP.
            self::$pdo = new PDO('sqlite:' . $c['path'], null, null, $options);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
            self::$pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $c['host'], (int)$c['port'], $c['name'], $c['charset'] ?? 'utf8mb4'
            );
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'], $options);
            self::$pdo->exec("SET time_zone = '+08:00'");
            self::$pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
        }
        return self::$pdo;
    }

    public static function driver(): string
    {
        self::pdo();
        return self::$driver;
    }

    /** Row-lock clause for SELECTs inside transactions (InnoDB). */
    public static function forUpdate(): string
    {
        return self::driver() === 'mysql' ? ' FOR UPDATE' : '';
    }
}

function db(): PDO
{
    return DB::pdo();
}

/** Prepare + execute with typed binding (ints stay ints, so LIMIT ? works). */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    foreach ($params as $key => $value) {
        $name = is_int($key) ? $key + 1 : (str_starts_with((string)$key, ':') ? $key : ':' . $key);
        if (is_int($value)) {
            $stmt->bindValue($name, $value, PDO::PARAM_INT);
        } elseif (is_bool($value)) {
            $stmt->bindValue($name, $value ? 1 : 0, PDO::PARAM_INT);
        } elseif ($value === null) {
            $stmt->bindValue($name, null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue($name, (string)$value, PDO::PARAM_STR);
        }
    }
    $stmt->execute();
    return $stmt;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_val(string $sql, array $params = []): mixed
{
    $val = q($sql, $params)->fetchColumn();
    return $val === false ? null : $val;
}

function last_id(): int
{
    return (int)db()->lastInsertId();
}

/**
 * Run $fn inside a transaction. Rolls back on any exception and rethrows.
 */
function tx(callable $fn): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $fn($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function is_duplicate_key(Throwable $e): bool
{
    if (!$e instanceof PDOException) {
        return false;
    }
    $info = $e->errorInfo ?? [];
    return ($info[0] ?? '') === '23000' && (int)($info[1] ?? 0) === 1062
        || str_contains($e->getMessage(), 'UNIQUE constraint failed');
}
