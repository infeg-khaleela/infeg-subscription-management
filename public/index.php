<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\{Auth, Repository, SubscriptionService, ChargeService, NotificationService, ReportService, ChurnService, Mailer};

$page = $_GET['page'] ?? 'dashboard';
$repo = new Repository();
$go = function (string $p, ?string $msg = null, string $type = 'ok'): never {
    if ($msg) $_SESSION['flash'] = [$type, $msg];
    header("Location: index.php?page=$p"); exit;
};
function render(string $view, array $v = []): never {
    global $org, $page, $repo;
    extract($v); ob_start(); require __DIR__."/../views/$view.php"; $content = ob_get_clean();
    require __DIR__.'/../views/layout.php'; exit;
}
$baseUrl = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/index.php';
$org = $repo->org();

// ---- Public pages ----
if ($page === 'logout') { Auth::logout(); header('Location: index.php?page=login' . (isset($_GET['expired']) ? '&expired=1' : '')); exit; }
if (in_array($page, ['login', 'forgot', 'reset'], true)) {
    $error = $notice = $devLink = null;
    if (isset($_GET['expired'])) $notice = 'You were signed out after 5 minutes of inactivity. Please sign in again.'; $token = $_GET['token'] ?? $_POST['token'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!Auth::verifyCsrf($_POST['csrf'] ?? null)) $error = 'Session expired. Reload and try again.';
        elseif ($page === 'login') {
            if (Auth::attempt(trim($_POST['username'] ?? ''), $_POST['password'] ?? '', !empty($_POST['remember']))) $go('dashboard');
            $error = 'Username or password is incorrect.';
        } elseif ($page === 'forgot') {
            $link = Auth::requestReset(trim($_POST['ident'] ?? ''), $baseUrl);
            $notice = 'If that account exists, a reset link has been emailed. It is valid for 1 hour.';
            if ($link && ((require __DIR__.'/../config.php')['dev_show_links'] ?? false)) $devLink = $link;
        } else {
            $pw = $_POST['password'] ?? '';
            if (strlen($pw) < 8 || $pw !== ($_POST['confirm'] ?? '')) $error = 'Password must be at least 8 characters and match the confirmation.';
            elseif (!Auth::resetPassword($token, $pw)) $error = 'This reset link is invalid or has expired. Request a new one.';
            else { $_SESSION['flash'] = ['ok', 'Password changed. Sign in with your new password.']; header('Location: index.php?page=login'); exit; }
        }
    }
    require __DIR__."/../views/$page.php"; exit;
}
if (!Auth::user()) $go('login');
if (Auth::idleExpired(300)) {   // sign out after 5 minutes without activity
    Auth::logout();
    if ($page === 'api') { http_response_code(401); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'message' => 'Session expired.']); exit; }
    header('Location: index.php?page=login&expired=1'); exit;
}

// ---- JSON API ----
if ($page === 'api') {
    header('Content-Type: application/json');
    try {
        if (!Auth::verifyCsrf($_SERVER['HTTP_X_CSRF'] ?? null)) throw new RuntimeException('Session expired. Reload the page.');
        $in = json_decode(file_get_contents('php://input'), true) ?? [];
        $svc = new SubscriptionService(); $id = (int)($in['id'] ?? 0);
        echo json_encode(['ok' => true, 'data' => match ($in['action'] ?? '') {
            'toggle' => $svc->toggle($id, (string)($in['status'] ?? '')),
            'delete' => $svc->delete($id),
            'reminder_flag' => $repo->reminderFlag($id, (string)($in['type'] ?? ''), (int)($in['on'] ?? 0)),
            'send_reminder' => (new NotificationService())->sendNow($id),
            'log_whatsapp' => $repo->logWhatsAppOpened($id),
            default => throw new RuntimeException('Unknown action.'),
        }]);
    } catch (Throwable $t) { http_response_code(422); echo json_encode(['ok' => false, 'message' => $t->getMessage()]); }
    exit;
}

// ---- Report CSV download ----
if ($page === 'report_download') {
    $type = array_key_exists($_GET['type'] ?? '', ReportService::TYPES) ? $_GET['type'] : 'subscribers';
    $ok = fn($v, $dflt) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? $v : $dflt;
    [$title, $head, $rows] = ReportService::build($type, $ok($_GET['from'] ?? '', date('Y-01-01')), $ok($_GET['to'] ?? '', date('Y-m-d')));
    App\Audit::log('report.download', "$title (" . count($rows) . ' rows)');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $type . '_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF"; $o = fopen('php://output', 'w'); fputcsv($o, $head); foreach ($rows as $r) fputcsv($o, $r); exit;
}

// ---- Form posts ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Auth::verifyCsrf($_POST['csrf'] ?? null)) throw new RuntimeException('Session expired. Reload and try again.');
        $p = array_map(fn($v) => is_string($v) ? trim($v) : $v, $_POST);
        if (in_array($p['action'] ?? '', ['save_plan', 'save_sub', 'add_charge', 'save_app'], true) && !Auth::consumeOnce($p['once'] ?? null)) {
            if (empty($p['once'])) throw new RuntimeException('Please reload the page and try again.');
            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php')); exit;   // double-click: the first request already handled it
        }
        switch ($p['action'] ?? '') {
            case 'save_app': $repo->saveApplication($p); $go('applications', empty($p['id']) ? 'Application added.' : 'Application updated.');
            case 'delete_app': $repo->deleteApplication((int)$p['id']); $go('applications', 'Application deleted.');
            case 'save_plan': $repo->savePlan($p); $go('plans&app=' . (int)$p['application_id'], empty($p['id']) ? 'Plan added.' : 'Plan updated.');
            case 'delete_plan': $repo->deletePlan((int)$p['id']); $go('plans&app=' . (int)$p['application_id'], 'Plan deleted.');
            case 'save_sub':
                [$id, $new] = $repo->saveSub($p);
                if (!$new) $go('subscribers', 'Subscriber updated.');
                $sent = (new SubscriptionService())->welcome($id);
                $go('subscribers', $sent ? 'Subscriber added. A confirmation email was sent to the subscriber.' : 'Subscriber added, but the confirmation email could not be sent. Check the SMTP settings in config.php.', $sent ? 'ok' : 'err');
            case 'delete_sub': (new SubscriptionService())->delete((int)$p['id']); $go('subscribers', 'Subscriber deleted.');
            case 'add_charge':
                $o = (new ChargeService())->record((int)$p['subscription_id'], (int)$p['months'], (float)$p['list'], (float)$p['amount'], $p['mode'], $p['reference'] ?? '', $p['status']);
                $go('billing', "Charge $o recorded.");
            case 'save_notif': $repo->saveNotif($p); $go('notifications', 'Reminder rules saved.');
            case 'test_mail':
                $to = $p['to'] ?? '';
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid email address.');
                $ok = (new Mailer())->send($to, 'Test email from Infeg Billing', 'If you can read this, your email settings work.', 'test');
                $go('notifications', $ok ? "Test email sent to $to." : 'Email failed: ' . Mailer::$lastError, $ok ? 'ok' : 'err');
            case 'run_reminders': $a = (new SubscriptionService())->expireTrials(); $b = (new NotificationService())->run(); $go('notifications', "Done. Trials moved to pending: $a. Reminders sent: $b.");
            case 'run_churn': $m = (new ChurnService())->run(); $go('churn', 'Analysis complete (' . ($m['method'] === 'random_forest' ? 'Random Forest' : 'rule-based') . ').');
            case 'import_activity':
                if (empty($_FILES['csv']['tmp_name'])) throw new RuntimeException('Choose a CSV file.');
                $go('churn', (new ChurnService())->importCsv($_FILES['csv']['tmp_name']) . ' activity rows imported. Run the analysis to refresh scores.');
            case 'save_account': $repo->saveAccount($p); $go('settings', 'Account updated.');
            case 'save_org':
                $repo->saveOrg($p);
                if (!empty($_FILES['logo']['name'])) {
                    $f = $_FILES['logo'];
                    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Logo upload failed (PHP error code ' . $f['error'] . '). The file may exceed upload_max_filesize.');
                    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'])] ?? null;
                    if (!$ext || $f['size'] > 2097152) throw new RuntimeException('Logo must be PNG, JPG or WebP under 2 MB.');
                    $dir = __DIR__ . '/uploads'; $name = 'logo_' . bin2hex(random_bytes(6)) . ".$ext";
                    if ((!is_dir($dir) && !mkdir($dir, 0755, true)) || !move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new RuntimeException('Could not save the logo. Make sure public/uploads exists and is writable.');
                    $repo->setLogo("uploads/$name");
                }
                $go('settings', 'Settings saved.');
        }
    } catch (Throwable $t) { $_SESSION['flash'] = ['err', $t->getMessage()]; header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php')); exit; }
}

// ---- Pages ----
switch ($page) {
    case 'dashboard': render('dashboard', ['title' => 'Dashboard', 'newClients' => $repo->newClientsMonthly(), 'k' => $repo->kpis(), 'subs' => $repo->subs(), 'apps' => $repo->applications()]);
    case 'applications': render('applications', ['title' => 'Applications', 'apps' => $repo->applications()]);
    case 'plans':
        $app = $repo->application((int)($_GET['app'] ?? 0)) ?? $go('applications', 'Choose an application first.', 'err');
        render('plans', ['title' => $app['name'] . ' · plans', 'app' => $app, 'plans' => $repo->plans((int)$app['id'])]);
    case 'subscribers': render('subscribers', ['title' => 'Subscribers', 'subs' => $repo->subs(), 'chargeSubs' => $repo->subs(), 'apps' => $repo->applications(), 'allPlans' => $repo->plansAll()]);
    case 'billing': render('billing', ['title' => 'Billing', 'apps' => $repo->applications(), 'charges' => $repo->charges(), 'chargeSubs' => $repo->subs()]);
    case 'sales':
        $ok = fn($v, $dflt) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? $v : $dflt;
        $curs = $repo->currencies(); $cur = in_array($_GET['cur'] ?? '', $curs, true) ? $_GET['cur'] : ($curs[0] ?? 'INR');
        $from = $ok($_GET['from'] ?? '', date('Y-m-d', strtotime('-11 months', strtotime(date('Y-m-01'))))); $to = $ok($_GET['to'] ?? '', date('Y-m-d'));
        render('sales', ['title' => 'Sales', 'curs' => $curs, 'cur' => $cur, 'from' => $from, 'to' => $to, 'sales' => $repo->sales($from, $to, $cur)]);
    case 'reports':
        $type = array_key_exists($_GET['type'] ?? '', ReportService::TYPES) ? $_GET['type'] : 'subscribers';
        $ok = fn($v, $dflt) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? $v : $dflt;
        $from = $ok($_GET['from'] ?? '', date('Y-01-01')); $to = $ok($_GET['to'] ?? '', date('Y-m-d'));
        render('reports', ['title' => 'Reports', 'type' => $type, 'from' => $from, 'to' => $to, 'preview' => isset($_GET['type']) ? ReportService::build($type, $from, $to) : null]);
    case 'notifications': render('notifications', ['title' => 'Notifications', 'n' => $repo->notif(), 'subs' => $repo->subs(), 'log' => $repo->messageLog(null, 100), 'adminEmail' => $repo->admin()['email'] ?? '']);
    case 'report':
        $r = $repo->report((int)($_GET['id'] ?? 0)) ?? $go('subscribers', 'Subscriber not found.', 'err');
        render('report', ['title' => $r['s']['subscriber_name'], 'msgs' => $repo->messageLog((int)$r['s']['id'], 100), 'r' => $r, 'chargeSubs' => [$r['s']]]);
    case 'churn': $cs = new ChurnService(); render('churn', ['title' => 'Churn risk', 'rows' => $cs->scores(), 'meta' => $cs->meta()]);
    case 'settings': render('settings', ['title' => 'Settings', 'admin' => $repo->admin()]);
    case 'audit': render('audit', ['title' => 'Audit log', 'logs' => $repo->audit()]);
    default: $go('dashboard');
}
