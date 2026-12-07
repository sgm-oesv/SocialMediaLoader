<?php
declare(strict_types=1);

namespace SMF;

use PDO;

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $cfg = smf_config()['db'] ?? [];
            $driver = $cfg['driver'] ?? 'mysql';
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            if ($driver === 'sqlite') {
                self::$pdo = new PDO($cfg['dsn'] ?? 'sqlite:' . dirname(__DIR__) . '/smf.db', null, null, $options);
                self::$pdo->exec('PRAGMA foreign_keys = ON');
            } else {
                $dsn = $cfg['dsn']
                    ?? sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                        $cfg['host'] ?? '127.0.0.1', $cfg['port'] ?? 3306, $cfg['name'] ?? 'socialmedialoader');
                self::$pdo = new PDO($dsn, (string)($cfg['user'] ?? ''), (string)($cfg['pass'] ?? ''), $options);
                self::$pdo->exec("SET NAMES utf8mb4");
            }
        }
        return self::$pdo;
    }

    public static function driver(): string
    {
        return smf_config()['db']['driver'] ?? 'mysql';
    }

    public static function schemaFile(): string
    {
        return dirname(__DIR__) . '/sql/schema.' . (self::driver() === 'sqlite' ? 'sqlite' : 'mysql') . '.sql';
    }

    /** Legt das Schema an (CREATE TABLE IF NOT EXISTS — idempotent). */
    public static function installSchema(): void
    {
        $sql = file_get_contents(self::schemaFile());
        if ($sql === false) {
            throw new \RuntimeException('Schema-Datei fehlt: ' . self::schemaFile());
        }
        foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $stmt) {
            // Kommentarzeilen entfernen, dann leere Statements überspringen
            $lines = array_filter(array_map('trim', explode("\n", (string)$stmt)),
                static fn($l) => $l !== '' && !str_starts_with($l, '--'));
            $stmt = implode("\n", $lines);
            if ($stmt !== '') {
                self::pdo()->exec($stmt);
            }
        }
    }

    public static function tableExists(string $table): bool
    {
        if (self::driver() === 'sqlite') {
            $st = self::pdo()->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name = ?");
            $st->execute([$table]);
            return (bool)$st->fetch();
        }
        // MySQL erlaubt bei SHOW TABLES LIKE keine gebundenen Parameter (?) —
        // Wert deshalb per quote() inline einbauen (PDOException 1064 sonst).
        $st = self::pdo()->query('SHOW TABLES LIKE ' . self::pdo()->quote($table));
        return (bool)$st->fetch();
    }
}
