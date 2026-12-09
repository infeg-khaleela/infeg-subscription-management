<?php
declare(strict_types=1);
if (!empty((require __DIR__.'/../config.php')['production'])) {   // live server: never show errors to visitors
    ini_set('display_errors', '0'); ini_set('log_errors', '1'); ini_set('error_log', __DIR__.'/../storage/php-errors.log');
}
spl_autoload_register(fn($c) => is_file($f = __DIR__.'/'.basename(str_replace('\\','/',$c)).'.php') ? require $f : null);
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', '1800');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}
function e(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function money(int $minor, string $cur = 'INR'): string { return App\Currency::fmt($minor, $cur); }
function moneyList(array $m): string { if (!$m) return money(0); $o = []; foreach ($m as $c => $v) $o[] = money((int)$v, $c); return implode(' · ', $o); }
function d(?string $v): string { return $v ? date('d M Y', strtotime($v)) : '—'; }
function logo_url(?string $p): string { return $p ? rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/' . ltrim($p, '/') : ''; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(App\Auth::csrf()) . '">'; }
function field(string $n, string $l, string $r = '', string $t = 'text', string $x = ''): string { return '<label class="block text-sm">' . $l . '<input type="' . $t . '" name="' . $n . '" data-rules="' . $r . '" ' . $x . ' class="inp"></label>'; }
function modal_open(string $id, string $action, string $title): string { return '<dialog id="' . $id . '" class="w-full max-w-lg rounded-xl p-0 backdrop:bg-slate-900/40"><form method="post" class="js-form space-y-3 p-6" novalidate><h2 class="dlg-title text-lg font-semibold">' . $title . '</h2>' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id"><input type="hidden" name="once" value="' . App\Auth::onceToken() . '">'; }
function modal_close(string $label): string { return '<div class="flex justify-end gap-2 pt-2"><button type="button" data-close class="btn">Cancel</button><button class="btn btn-p">' . $label . '</button></div></form></dialog>'; }
function badge(string $s): string {
    static $c = ['active' => 'bg-emerald-100 text-emerald-800', 'paid' => 'bg-emerald-100 text-emerald-800', 'trial' => 'bg-sky-100 text-sky-800', 'pending_payment' => 'bg-amber-100 text-amber-800', 'pending' => 'bg-amber-100 text-amber-800', 'inactive' => 'bg-red-100 text-red-800', 'failed' => 'bg-red-100 text-red-800'];
    return '<span class="badge rounded-full px-2 py-0.5 text-xs ' . ($c[$s] ?? 'bg-slate-200 text-slate-700') . '">' . e(str_replace('_', ' ', $s)) . '</span>';
}
function due_html(?string $dt): string {
    if (!$dt) return '—';
    $over = strtotime(substr($dt, 0, 10)) < strtotime(date('Y-m-d'));
    return '<span class="' . ($over ? 'text-red-600' : '') . '">' . d($dt) . '</span>' . ($over ? '<div class="text-xs text-red-500">overdue</div>' : '');
}
function next_bill(array $s): string {
    return match ($s['status']) {
        'trial' => due_html($s['trial_ends_at']),
        'active' => due_html($s['period_end']),
        'pending_payment' => $s['period_end'] ? due_html($s['period_end']) : '<span class="text-amber-600">Due now</span>',
        default => '—',
    };
}
function bill_status(array $s): string {
    if ((int)$s['total_paise'] === 0) return 'Free';
    if ($s['status'] === 'trial') return 'Trial';
    if ($s['period_end'] && strtotime(substr($s['period_end'], 0, 10)) < strtotime(date('Y-m-d'))) return 'Overdue';
    return ($s['status'] === 'pending_payment' || !$s['period_end']) ? 'Payment due' : 'Paid';
}
function wa_text(array $s): string {
    $t = match (true) {
        $s['status'] === 'trial' => "Hi {$s['subscriber_name']}, your {$s['plan_name']} free trial ends on " . d($s['trial_ends_at']) . '. Please arrange payment to continue.',
        $s['status'] === 'active' => "Hi {$s['subscriber_name']}, your {$s['plan_name']} plan ends on " . d($s['period_end']) . '. Please renew to avoid interruption.',
        default => "Hi {$s['subscriber_name']}, your {$s['plan_name']} payment is pending. Please pay at your earliest convenience.",
    };
    return $t . " (Subscriber ID {$s['subscriber_id']})";
}
function wa_link(array $s): ?string {
    $n = App\WhatsApp::phone($s['phone'] ?? null);
    return $n ? 'https://wa.me/' . $n . '?text=' . rawurlencode(wa_text($s)) : null;
}
function icon(string $n, string $c = 'h-4 w-4'): string {
    static $p = [
        'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'tag' => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
        'receipt' => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/>',
        'chart' => '<line x1="12" x2="12" y1="20" y2="10"/><line x1="18" x2="18" y1="20" y2="4"/><line x1="6" x2="6" y1="20" y2="16"/>',
        'file' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        'settings' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
        'pencil' => '<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>',
        'trash' => '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>',
        'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'menu' => '<line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/>',
        'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'whatsapp' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'grid' => '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>',
        'eye' => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
    ];
    return '<svg class="' . $c . ' shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p[$n] . '</svg>';
}
