<?php
namespace Core;

/** Global key/value settings stored in the `settings` table. */
class Settings {
    private static ?array $cache = null;

    public static function all(): array {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Database::getInstance()->query("SELECT name, value FROM settings") as $row) {
                self::$cache[$row['name']] = (string)$row['value'];
            }
        }
        return self::$cache;
    }

    public static function get(string $name, string $default = ''): string {
        return self::all()[$name] ?? $default;
    }

    public static function bool(string $name): bool {
        return self::get($name) === '1';
    }

    public static function set(array $values): void {
        $db = Database::getInstance();
        foreach ($values as $name => $value) {
            $db->query(
                "INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)",
                [$name, (string)$value]
            );
        }
        self::$cache = null;
        Checker::call('POST', '/api/settings/reload');
    }
}
