<?php
namespace App;
/** Sends through SMTP when config.php has an 'smtp' block, otherwise PHP mail(). Every email is logged with any error. */
final class Mailer {
    public static ?string $lastError = null;
    public static function sign(): string {
        return "\n\n— " . (Database::pdo()->query('SELECT company_name FROM organization_settings WHERE id=1')->fetchColumn() ?: 'Billing team');
    }
    public function send(string $to, string $subject, string $body, string $type, ?int $subId = null): bool {
        self::$lastError = null;
        $from = Database::pdo()->query('SELECT company_email FROM organization_settings WHERE id=1')->fetchColumn() ?: 'billing@localhost';
        $cfg = (require __DIR__.'/../config.php')['smtp'] ?? null;
        $body .= self::sign();
        try {
            if ($cfg && !empty($cfg['host'])) { $this->smtp($cfg, $to, $subject, $body, $from); $ok = true; }
            else { $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, "Content-Type: text/plain; charset=UTF-8\r\nFrom: $from"); if (!$ok) self::$lastError = 'No SMTP settings found in config.php, and PHP mail() is not set up on this server.'; }
        } catch (\Throwable $t) { $ok = false; self::$lastError = $t->getMessage(); }
        Database::pdo()->prepare('INSERT INTO mail_logs (to_email,subject,type,sent,error,subscription_id,channel,body) VALUES (?,?,?,?,?,?,?,?)')->execute([$to, $subject, $type, (int)$ok, $ok ? null : mb_substr((string)self::$lastError, 0, 250), $subId, 'email', $body]);
        return (bool)$ok;
    }
    private function smtp(array $c, string $to, string $subject, string $body, string $from): void {
        $v = $c['verify_ssl'] ?? true;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => $v, 'verify_peer_name' => $v, 'allow_self_signed' => !$v]]);
        $f = @stream_socket_client(($c['secure'] === 'ssl' ? 'ssl://' : '') . $c['host'] . ':' . $c['port'], $en, $es, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$f) throw new \RuntimeException("Could not connect to {$c['host']}:{$c['port']} — $es" . (str_contains((string)$es, 'ertificate') ? " (set 'verify_ssl' => false in config.php for local testing)" : '') . ' Check that extension=openssl is enabled in php.ini.');
        stream_set_timeout($f, 15);
        $rd = function () use ($f) { $r = ''; while ($l = fgets($f, 515)) { $r .= $l; if (substr($l, 3, 1) === ' ') break; } return $r; };
        $cmd = function (string $s, string $ok, string $label) use ($f, $rd) { if ($s !== '') fwrite($f, $s . "\r\n"); $r = $rd(); if (!str_starts_with($r, $ok)) throw new \RuntimeException("$label failed: " . trim(preg_replace('/\s+/', ' ', $r))); };
        $cmd('', '220', 'Connect');
        $cmd('EHLO localhost', '250', 'EHLO');
        if (($c['secure'] ?? '') === 'tls') {
            $cmd('STARTTLS', '220', 'STARTTLS');
            if (!stream_socket_enable_crypto($f, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new \RuntimeException('TLS handshake failed (try verify_ssl => false locally).');
            $cmd('EHLO localhost', '250', 'EHLO');
        }
        if (!empty($c['user'])) {
            $cmd('AUTH LOGIN', '334', 'AUTH'); $cmd(base64_encode(trim($c['user'])), '334', 'Username');
            $cmd(base64_encode(str_replace(' ', '', $c['pass'])), '235', 'Password (use a Gmail App Password, not your normal password)');
        }
        $fa = $c['from'] ?? $from;
        $cmd("MAIL FROM:<$fa>", '250', 'MAIL FROM'); $cmd("RCPT TO:<$to>", '250', 'RCPT TO'); $cmd('DATA', '354', 'DATA');
        fwrite($f, "From: $fa\r\nTo: $to\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body)) . "\r\n.\r\n");
        $cmd('', '250', 'Sending message');
        fwrite($f, "QUIT\r\n"); fclose($f);
    }
}
