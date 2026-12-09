<?php
namespace App;
final class Auth {
    public static function attempt(string $u, string $p, bool $remember = false): bool {
        $s = Database::pdo()->prepare('SELECT * FROM admins WHERE username=? AND is_active=1');
        $s->execute([$u]);
        $a = $s->fetch();
        if (!$a || !password_verify($p, $a['password_hash'])) return false;
        session_regenerate_id(true);
        $_SESSION['admin'] = ['id' => (int)$a['id'], 'name' => $a['full_name'], 'role' => $a['role']];
        $_SESSION['last'] = time();
        return true;
    }
    /** True when the session has been idle longer than $max seconds; otherwise refreshes the activity clock. */
    public static function idleExpired(int $max = 300): bool {
        $now = time();
        if (isset($_SESSION['last']) && $now - $_SESSION['last'] > $max) return true;
        $_SESSION['last'] = $now; return false;
    }
    /** One-time form tokens: a second submit of the same form (double-click) is recognised and ignored. */
    public static function onceToken(): string {
        $t = bin2hex(random_bytes(8)); $a = $_SESSION['once'] ?? []; $a[$t] = 1;
        $_SESSION['once'] = array_slice($a, -200, null, true); return $t;
    }
    public static function consumeOnce(?string $t): bool {
        if (is_string($t) && isset($_SESSION['once'][$t])) { unset($_SESSION['once'][$t]); return true; }
        return false;
    }
    public static function user(): ?array { return $_SESSION['admin'] ?? null; }
    public static function id(): ?int { return $_SESSION['admin']['id'] ?? null; }
    public static function logout(): void { $_SESSION = []; session_destroy(); }
    public static function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
    public static function verifyCsrf(?string $t): bool { return is_string($t) && hash_equals(self::csrf(), $t); }

    /** Emails a one-hour reset link. Returns the link (or null if no such account) so dev mode can show it. */
    public static function requestReset(string $ident, string $baseUrl): ?string {
        $db = Database::pdo();
        $s = $db->prepare('SELECT * FROM admins WHERE (username=? OR email=?) AND is_active=1 LIMIT 1');
        $s->execute([$ident, $ident]);
        if (!$a = $s->fetch()) return null;
        $token = bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO password_resets (admin_id,token_hash,expires_at) VALUES (?,?,DATE_ADD(NOW(), INTERVAL 1 HOUR))')->execute([$a['id'], hash('sha256', $token)]);
        $link = "$baseUrl?page=reset&token=$token";
        $to = $a['email'] ?: $db->query('SELECT company_email FROM organization_settings WHERE id=1')->fetchColumn();
        (new Mailer())->send($to, 'Reset your password', "Hello {$a['full_name']},\n\nUse this link to set a new password (valid for 1 hour):\n$link\n\nIf you didn't ask for this, ignore this email.", 'password_reset');
        return $link;
    }
    public static function resetPassword(string $token, string $pw): bool {
        $db = Database::pdo();
        $s = $db->prepare('SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW()');
        $s->execute([hash('sha256', $token)]);
        if (!$r = $s->fetch()) return false;
        $db->prepare('UPDATE admins SET password_hash=? WHERE id=?')->execute([password_hash($pw, PASSWORD_BCRYPT), $r['admin_id']]);
        $db->prepare('UPDATE password_resets SET used_at=NOW() WHERE id=?')->execute([$r['id']]);
        $db->prepare("INSERT INTO audit_logs (admin_id,action,detail) VALUES (?,?,?)")->execute([$r['admin_id'], 'account.password_reset', 'Password reset via email link']);
        return true;
    }
}
