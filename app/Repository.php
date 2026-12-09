<?php
namespace App;
use PDO;
final class Repository {
    private PDO $db;
    public function __construct() { $this->db = Database::pdo(); }
    private function q(string $sql, array $p = []): \PDOStatement { $s = $this->db->prepare($sql); $s->execute($p); return $s; }
    private function diff(array $old, array $new): string {
        $c = [];
        foreach ($old as $k => $v) if ((string)$v !== (string)$new[$k]) $c[] = "$k: " . ($v === '' ? '—' : $v) . ' → ' . ($new[$k] === '' ? '—' : $new[$k]);
        return $c ? implode('; ', $c) : 'no field changes';
    }
    // ---- Organization & account ----
    public function org(): array { return $this->q('SELECT * FROM organization_settings WHERE id=1')->fetch(); }
    public function saveOrg(array $d): void {
        $o = $this->org();
        $this->q('UPDATE organization_settings SET company_name=?, company_email=?, gstin=?, state_code=? WHERE id=1', [$d['company_name'], $d['company_email'], strtoupper($d['gstin']) ?: null, $d['state_code']]);
        Audit::log('settings.update', $this->diff(['Name' => $o['company_name'], 'Email' => $o['company_email'], 'GSTIN' => (string)$o['gstin'], 'State' => $o['state_code']], ['Name' => $d['company_name'], 'Email' => $d['company_email'], 'GSTIN' => strtoupper($d['gstin']), 'State' => $d['state_code']]));
    }
    public function setLogo(string $path): void { $this->q('UPDATE organization_settings SET company_logo=? WHERE id=1', [$path]); Audit::log('settings.logo', 'Company logo changed'); }
    public function admin(): array { return $this->q('SELECT * FROM admins WHERE id=?', [Auth::id()])->fetch(); }
    public function saveAccount(array $d): void {
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('Enter a valid account email.');
        if ($d['password'] !== '' && (strlen($d['password']) < 8 || $d['password'] !== $d['confirm'])) throw new \RuntimeException('Password must be at least 8 characters and match the confirmation.');
        $this->q('UPDATE admins SET full_name=?, email=? WHERE id=?', [$d['full_name'], $d['email'], Auth::id()]);
        if ($d['password'] !== '') $this->q('UPDATE admins SET password_hash=? WHERE id=?', [password_hash($d['password'], PASSWORD_BCRYPT), Auth::id()]);
        Audit::log('account.update', 'Account details' . ($d['password'] !== '' ? ' and password' : '') . ' updated');
    }
    // ---- Applications ----
    public function applications(): array {
        return $this->q("SELECT a.*, (SELECT COUNT(*) FROM plans p WHERE p.application_id=a.id AND p.deleted_at IS NULL) plan_count,
            (SELECT COUNT(*) FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE p.application_id=a.id AND s.deleted_at IS NULL) sub_count
            FROM applications a WHERE a.deleted_at IS NULL ORDER BY a.name")->fetchAll();
    }
    public function application(int $id): ?array { return $this->q('SELECT * FROM applications WHERE id=? AND deleted_at IS NULL', [$id])->fetch() ?: null; }
    public function saveApplication(array $d): void {
        $url = $d['url'] ?? '';
        if ($d['name'] === '') throw new \RuntimeException('Application name is required.');
        if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) throw new \RuntimeException('Enter a full URL starting with http:// or https://.');
        if ($this->q('SELECT 1 FROM applications WHERE LOWER(name)=LOWER(?) AND deleted_at IS NULL AND id<>?', [$d['name'], (int)($d['id'] ?? 0)])->fetch()) throw new \RuntimeException("An application named “{$d['name']}” already exists.");
        if (!empty($d['id'])) {
            $o = $this->application((int)$d['id']) ?? throw new \RuntimeException('Application not found.');
            $this->q('UPDATE applications SET name=?, url=?, description=? WHERE id=?', [$d['name'], $url ?: null, $d['description'] ?: null, $o['id']]);
            Audit::log('application.update', "{$o['name']} — " . $this->diff(['Name' => $o['name'], 'URL' => (string)$o['url'], 'Description' => (string)$o['description']], ['Name' => $d['name'], 'URL' => $url, 'Description' => $d['description']]));
        } else {
            $this->q('INSERT INTO applications (name,url,description) VALUES (?,?,?)', [$d['name'], $url ?: null, $d['description'] ?: null]);
            Audit::log('application.create', $d['name'] . ($url ? " ($url)" : ''));
        }
    }
    public function deleteApplication(int $id): void {
        $a = $this->application($id) ?? throw new \RuntimeException('Application not found.');
        $n = (int)$this->q('SELECT COUNT(*) FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE p.application_id=? AND s.deleted_at IS NULL', [$id])->fetchColumn();
        if ($n > 0) throw new \RuntimeException("$n current subscriber(s) use this application’s plans. Delete them or move them first.");
        $this->q('UPDATE plans SET deleted_at=NOW() WHERE application_id=? AND deleted_at IS NULL', [$id]);
        $this->q('UPDATE applications SET deleted_at=NOW() WHERE id=?', [$id]);
        Audit::log('application.delete', $a['name']);
    }
    // ---- Subscription plans (belong to an application) ----
    public function plans(?int $app = null): array {
        return $this->q("SELECT pl.*, pl.amount_paise*pl.qty total_paise, (SELECT COUNT(*) FROM subscriptions s WHERE s.plan_id=pl.id AND s.deleted_at IS NULL) sub_count FROM plans pl WHERE pl.deleted_at IS NULL" . ($app ? ' AND pl.application_id=?' : '') . " ORDER BY pl.name", $app ? [$app] : [])->fetchAll();
    }
    public function plansAll(): array {
        return $this->q("SELECT pl.*, ap.name app_name FROM plans pl JOIN applications ap ON ap.id=pl.application_id WHERE pl.deleted_at IS NULL AND ap.deleted_at IS NULL ORDER BY ap.name, pl.name")->fetchAll();
    }
    public function savePlan(array $d): void {
        $app = $this->application((int)($d['application_id'] ?? 0)) ?? throw new \RuntimeException('Application not found.');
        $cur = strtoupper($d['currency'] ?? ''); $amt = (float)($d['amount'] ?? -1); $qty = (int)($d['qty'] ?? 0); $mo = (int)($d['months'] ?? 0);
        if (!isset(Currency::LIST[$cur])) throw new \RuntimeException('Choose a valid currency.');
        if ($d['name'] === '' || ($d['amount'] ?? '') === '' || $amt < 0 || $qty < 1 || $mo < 1) throw new \RuntimeException('Plan name, amount (0 for a free plan), quantity and months are required.');
        if ($this->q('SELECT 1 FROM plans WHERE application_id=? AND LOWER(name)=LOWER(?) AND deleted_at IS NULL AND id<>?', [$app['id'], $d['name'], (int)($d['id'] ?? 0)])->fetch()) throw new \RuntimeException("{$app['name']} already has a plan named “{$d['name']}”.");
        $ap = (int)round($amt * 100);
        if (!empty($d['id'])) {
            $o = $this->q('SELECT * FROM plans WHERE id=?', [(int)$d['id']])->fetch() ?: throw new \RuntimeException('Plan not found.');
            $this->q('UPDATE plans SET name=?, currency=?, amount_paise=?, qty=?, months=? WHERE id=?', [$d['name'], $cur, $ap, $qty, $mo, $o['id']]);
            Audit::log('plan.update', "{$app['name']} / {$o['name']} — " . $this->diff(['Name' => $o['name'], 'Currency' => $o['currency'], 'Amount' => number_format($o['amount_paise'] / 100, 2, '.', ''), 'Qty' => $o['qty'], 'Months' => $o['months']], ['Name' => $d['name'], 'Currency' => $cur, 'Amount' => number_format($ap / 100, 2, '.', ''), 'Qty' => $qty, 'Months' => $mo]));
        } else {
            $this->q('INSERT INTO plans (application_id,name,currency,amount_paise,qty,months) VALUES (?,?,?,?,?,?)', [$app['id'], $d['name'], $cur, $ap, $qty, $mo]);
            Audit::log('plan.create', "{$app['name']} / {$d['name']} — " . money($ap, $cur) . " × $qty / $mo mo");
        }
    }
    public function deletePlan(int $id): void {
        $p = $this->q('SELECT * FROM plans WHERE id=? AND deleted_at IS NULL', [$id])->fetch() ?: throw new \RuntimeException('Plan not found.');
        $n = (int)$this->q('SELECT COUNT(*) FROM subscriptions WHERE plan_id=? AND deleted_at IS NULL', [$id])->fetchColumn();
        if ($n > 0) {
            $names = $this->q('SELECT subscriber_name FROM subscriptions WHERE plan_id=? AND deleted_at IS NULL ORDER BY id LIMIT 3', [$id])->fetchAll(PDO::FETCH_COLUMN);
            throw new \RuntimeException("$n current subscriber(s) still use this plan (" . implode(', ', $names) . ($n > 3 ? ', …' : '') . '). Delete them or move them to another plan first.');
        }
        $this->q('UPDATE plans SET deleted_at=NOW() WHERE id=?', [$id]);
        Audit::log('plan.delete', $p['name']);
    }
    // ---- Subscriptions ----
    private const SUBSQL = "SELECT s.*, pl.name plan_name, pl.currency, pl.amount_paise, pl.qty, pl.months plan_months, pl.amount_paise*pl.qty total_paise, pl.application_id, ap.name app_name FROM subscriptions s JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id";
    public function subs(): array { return $this->q(self::SUBSQL . " WHERE s.deleted_at IS NULL ORDER BY s.id DESC")->fetchAll(); }
    public function sub(int $id): ?array { return $this->q(self::SUBSQL . " WHERE s.id=? AND s.deleted_at IS NULL", [$id])->fetch() ?: null; }
    /** @return array{0:int,1:bool} id and whether it was newly created */
    public function saveSub(array $d): array {
        if (($d['site_id'] ?? '') === '' || ($d['subscriber_name'] ?? '') === '' || !filter_var($d['email'] ?? '', FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('Application, plan, site ID, subscriber name and a valid email are required.');
        $plan = $this->q('SELECT pl.* FROM plans pl JOIN applications ap ON ap.id=pl.application_id WHERE pl.id=? AND pl.application_id=? AND pl.deleted_at IS NULL AND ap.deleted_at IS NULL', [(int)($d['plan_id'] ?? 0), (int)($d['application_id'] ?? 0)])->fetch() ?: throw new \RuntimeException('Choose an application and one of its plans.');
        if ($this->q('SELECT 1 FROM subscriptions WHERE deleted_at IS NULL AND LOWER(email)=LOWER(?) AND site_id=? AND plan_id=? AND id<>?', [$d['email'], $d['site_id'], $plan['id'], (int)($d['id'] ?? 0)])->fetch()) throw new \RuntimeException('This subscriber already has that plan for that site.');
        $newPlan = $this->q('SELECT ap.name FROM applications ap WHERE ap.id=?', [$plan['application_id']])->fetchColumn();
        if (!empty($d['id'])) {
            $o = $this->sub((int)$d['id']) ?? throw new \RuntimeException('Subscriber not found.');
            $this->q('UPDATE subscriptions SET site_id=?, subscriber_name=?, subscriber_address=?, email=?, phone=?, plan_id=? WHERE id=?', [$d['site_id'], $d['subscriber_name'], $d['subscriber_address'] ?: null, $d['email'], $d['phone'] ?: null, $plan['id'], $o['id']]);
            Audit::log('subscriber.update', "{$o['subscriber_id']} — " . $this->diff(
                ['Application' => $o['app_name'], 'Plan' => $o['plan_name'], 'Site ID' => $o['site_id'], 'Name' => $o['subscriber_name'], 'Address' => (string)$o['subscriber_address'], 'Email' => $o['email'], 'Phone' => (string)$o['phone']],
                ['Application' => $newPlan, 'Plan' => $plan['name'], 'Site ID' => $d['site_id'], 'Name' => $d['subscriber_name'], 'Address' => $d['subscriber_address'], 'Email' => $d['email'], 'Phone' => $d['phone']]));
            return [(int)$o['id'], false];
        }
        do { $sid = (string)random_int(1000000000, 9999999999); } while ($this->q('SELECT 1 FROM subscriptions WHERE subscriber_id=?', [$sid])->fetch());
        $free = (int)$plan['amount_paise'] * (int)$plan['qty'] === 0;   // free plans start active; paid plans wait for the first billing
        $this->q('INSERT INTO subscriptions (subscriber_id,site_id,subscriber_name,subscriber_address,email,phone,plan_id,license_key,status,activated_at,period_start) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())',
            [$sid, $d['site_id'], $d['subscriber_name'], $d['subscriber_address'] ?: null, $d['email'], $d['phone'] ?: null, $plan['id'], strtoupper(implode('-', str_split(bin2hex(random_bytes(8)), 4))), $free ? 'active' : 'pending_payment', $free ? date('Y-m-d H:i:s') : null]);
        $id = (int)$this->db->lastInsertId();
        Audit::log('subscriber.create', "$sid — {$d['subscriber_name']} on $newPlan / {$plan['name']}");
        return [$id, true];
    }
    public function kpis(): array {
        $one = fn(string $s) => (int)$this->q($s)->fetchColumn();
        $by = fn(string $s) => array_map('intval', array_column($this->q($s)->fetchAll(PDO::FETCH_NUM), 1, 0));
        return [
            'subs' => $one('SELECT COUNT(*) FROM subscriptions WHERE deleted_at IS NULL'),
            'new30' => $one('SELECT COUNT(*) FROM subscriptions WHERE deleted_at IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)'),
            'active' => $one("SELECT COUNT(*) FROM subscriptions WHERE status='active' AND deleted_at IS NULL"),
            'pending' => $one("SELECT COUNT(*) FROM subscriptions WHERE status='pending_payment' AND deleted_at IS NULL"),
            'revenue' => $by("SELECT currency, SUM(amount_paise) FROM charges WHERE status='paid' GROUP BY currency"),
            'mrr' => $by("SELECT pl.currency, SUM(pl.amount_paise*pl.qty/pl.months) FROM subscriptions s JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id WHERE s.status='active' AND s.deleted_at IS NULL GROUP BY pl.currency"),
        ];
    }
    public function newClientsMonthly(): array {
        $rows = array_column($this->q("SELECT DATE_FORMAT(created_at,'%Y-%m') m, COUNT(*) n FROM subscriptions WHERE deleted_at IS NULL AND created_at >= DATE_SUB(DATE_FORMAT(CURDATE(),'%Y-%m-01'), INTERVAL 11 MONTH) GROUP BY m")->fetchAll(PDO::FETCH_NUM), 1, 0);
        $out = []; for ($i = 11; $i >= 0; $i--) { $m = date('Y-m', strtotime("first day of -$i month")); $out[$m] = (int)($rows[$m] ?? 0); }
        return $out;
    }
    public function messageLog(?int $subId = null, int $limit = 100): array {
        return $this->q("SELECT m.*, s.subscriber_name, ap.name app_name FROM mail_logs m LEFT JOIN subscriptions s ON s.id=m.subscription_id LEFT JOIN plans pl ON pl.id=s.plan_id LEFT JOIN applications ap ON ap.id=pl.application_id" . ($subId ? ' WHERE m.subscription_id=?' : '') . " ORDER BY m.id DESC LIMIT " . (int)$limit, $subId ? [$subId] : [])->fetchAll();
    }
    public function logWhatsAppOpened(int $id): void {
        $s = $this->sub($id) ?? throw new \RuntimeException('Subscription not found.');
        $text = wa_text($s);
        $this->q("INSERT INTO mail_logs (to_email,subject,type,sent,subscription_id,channel,body) VALUES (?,?,?,1,?,'whatsapp',?)", [WhatsApp::phone($s['phone']) ?? (string)$s['phone'], mb_substr($text, 0, 120), 'wa_manual', $id, $text]);
    }
    // ---- Billing / charges ----
    public function charges(): array {
        return $this->q("SELECT c.*, s.subscriber_id, s.subscriber_name, ap.name app_name, pl.name plan_name FROM charges c JOIN subscriptions s ON s.id=c.subscription_id JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id ORDER BY c.id DESC LIMIT 500")->fetchAll();
    }
    public function report(int $id): ?array {
        $s = $this->sub($id);
        if (!$s) return null;
        $ch = $this->q('SELECT * FROM charges WHERE subscription_id=? ORDER BY id DESC', [$id])->fetchAll();
        $paid = array_filter($ch, fn($c) => $c['status'] === 'paid');
        return ['s' => $s, 'charges' => $ch, 'months' => array_sum(array_column($paid, 'months')), 'paid' => ['t' => array_sum(array_column($paid, 'amount_paise')), 'c' => $s['currency']]];
    }
    // ---- Sales ----
    public function currencies(): array { return $this->q("SELECT DISTINCT currency FROM charges WHERE status='paid' ORDER BY currency")->fetchAll(PDO::FETCH_COLUMN); }
    public function sales(string $from, string $to, string $cur): array {
        $p = [$cur, $from, $to];
        return [
            'monthly' => $this->q("SELECT DATE_FORMAT(charged_at,'%Y-%m') m, SUM(amount_paise) t, COUNT(*) n FROM charges WHERE status='paid' AND currency=? AND DATE(charged_at) BETWEEN ? AND ? GROUP BY m ORDER BY m", $p)->fetchAll(),
            'list' => $this->q("SELECT c.*, s.subscriber_name, ap.name app_name, pl.name plan_name FROM charges c JOIN subscriptions s ON s.id=c.subscription_id JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id WHERE c.status='paid' AND c.currency=? AND DATE(c.charged_at) BETWEEN ? AND ? ORDER BY c.charged_at DESC", $p)->fetchAll(),
        ];
    }
    // ---- Notifications ----
    public function notif(): array { return $this->q('SELECT * FROM notification_settings WHERE id=1')->fetch(); }
    public function saveNotif(array $d): void {
        $n = fn($k) => max(0, min(90, (int)($d[$k] ?? 0)));
        $this->q('UPDATE notification_settings SET trial_days_before=?, payment_days_before=?, overdue_days_after=?, trial_on=?, payment_on=?, overdue_on=? WHERE id=1', [$n('trial_days_before'), $n('payment_days_before'), $n('overdue_days_after'), (int)isset($d['trial_on']), (int)isset($d['payment_on']), (int)isset($d['overdue_on'])]);
        Audit::log('notification.settings', "Trial {$n('trial_days_before')}d before, payment {$n('payment_days_before')}d before, overdue {$n('overdue_days_after')}d after");
    }
    public function reminderFlag(int $id, string $type, int $on): void {
        if (!in_array($type, ['trial', 'payment', 'overdue'], true)) throw new \RuntimeException('Unknown reminder type.');
        $s = $this->sub($id) ?? throw new \RuntimeException('Subscription not found.');
        $this->q("UPDATE subscriptions SET rem_$type=? WHERE id=?", [$on ? 1 : 0, $id]);
        Audit::log('notification.client', "{$s['subscriber_name']} ({$s['subscriber_id']}): $type reminder " . ($on ? 'on' : 'off'));
    }
    public function audit(): array { return $this->q('SELECT a.*, ad.username FROM audit_logs a LEFT JOIN admins ad ON ad.id=a.admin_id ORDER BY a.id DESC LIMIT 200')->fetchAll(); }
}
