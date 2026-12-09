<?php
namespace App;
/** Optional WhatsApp Business Cloud API sender. Does nothing unless config.php has a 'whatsapp' block. */
final class WhatsApp {
    private static function cfg(): ?array { $c = (require __DIR__.'/../config.php')['whatsapp'] ?? null; return $c && !empty($c['token']) && !empty($c['phone_number_id']) ? $c : null; }
    public static function phone(?string $p): ?string {
        $n = preg_replace('/\D+/', '', (string)$p);
        if (strlen($n) === 10) $n = ((require __DIR__.'/../config.php')['whatsapp']['country_code'] ?? '91') . $n;
        return strlen($n) >= 11 ? $n : null;
    }
    public function send(?string $phone, string $text, string $type, ?int $subId = null): bool {
        $c = self::cfg(); $to = self::phone($phone);
        if (!$c || !$to) return false;
        $err = null; $ok = false;
        $payload = ['messaging_product' => 'whatsapp', 'to' => $to];
        if (!empty($c['template']['name'])) {
            $payload += ['type' => 'template', 'template' => ['name' => $c['template']['name'], 'language' => ['code' => $c['template']['lang'] ?? 'en'], 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => trim(preg_replace('/\s+/', ' ', $text))]]]]]];
        } else $payload += ['type' => 'text', 'text' => ['body' => $text]];
        if (!function_exists('curl_init')) $err = 'PHP cURL extension is not enabled.';
        else {
            $h = curl_init("https://graph.facebook.com/v20.0/{$c['phone_number_id']}/messages");
            curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => $c['verify_ssl'] ?? true,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['token'], 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
            $res = curl_exec($h); $code = (int)curl_getinfo($h, CURLINFO_HTTP_CODE); $ok = $code >= 200 && $code < 300;
            if (!$ok) $err = $res === false ? curl_error($h) : (json_decode($res, true)['error']['message'] ?? "HTTP $code");
            curl_close($h);
        }
        Database::pdo()->prepare('INSERT INTO mail_logs (to_email,subject,type,sent,error,subscription_id,channel,body) VALUES (?,?,?,?,?,?,?,?)')->execute([$to, mb_substr($text, 0, 120), 'wa_' . $type, (int)$ok, $err ? mb_substr($err, 0, 250) : null, $subId, 'whatsapp', $text]);
        return $ok;
    }
}
