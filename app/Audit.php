<?php
namespace App;
final class Audit {
    public static function log(string $action, string $detail): void {
        Database::pdo()->prepare('INSERT INTO audit_logs (admin_id,action,detail) VALUES (?,?,?)')->execute([Auth::id(), $action, mb_substr($detail, 0, 250)]);
    }
}
