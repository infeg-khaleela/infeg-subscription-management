<?php
namespace App;
final class Database {
    private static ?\PDO $pdo = null;
    public static function pdo(): \PDO {
        $c = (require __DIR__.'/../config.php')['db'];
        return self::$pdo ??= new \PDO($c['dsn'], $c['user'], $c['pass'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
    }
}
