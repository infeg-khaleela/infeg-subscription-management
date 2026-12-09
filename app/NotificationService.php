<?php
namespace App;
use PDO;
final class NotificationService {
    private PDO $db;
    public function __construct(private Mailer $mailer = new Mailer()) { $this->db = Database::pdo(); }
    private function claim(int $id, string $type, string $ref): bool {
        $s = $this->db->prepare('INSERT IGNORE INTO notification_log (subscription_id,type,ref_date) VALUES (?,?,?)');
        $s->execute([$id, $type, $ref]);
        return $s->rowCount() === 1;
    }
    private function send(array $s, string $type): void {
        [$subj, $msg] = match ($type) {
            'trial' => ["Your {$s['plan_name']} trial ends on " . d($s['trial_ends_at']), 'Your free trial is about to end. Please arrange payment to keep your service running.'],
            'payment' => ["Your {$s['plan_name']} plan ends on " . d($s['period_end']), 'Your plan is about to end. Please renew to avoid interruption.'],
            default => ["Payment overdue — {$s['plan_name']}", 'Your plan ended on ' . d($s['period_end']) . ' and payment is now overdue. Please pay as soon as possible.'],
        };
        $this->mailer->send($s['email'], $subj, "Hello {$s['subscriber_name']},\n\n$msg\n\nSubscriber ID: {$s['subscriber_id']}\nPlan: {$s['plan_name']}", $type . '_reminder', (int)$s['id']);
        (new WhatsApp())->send($s['phone'] ?? null, "$subj. $msg (Subscriber ID {$s['subscriber_id']})", $type . '_reminder', (int)$s['id']);
    }
    public function run(): int {
        $n = $this->db->query('SELECT * FROM notification_settings WHERE id=1')->fetch();
        $base = "SELECT s.*, pl.name plan_name FROM subscriptions s JOIN plans pl ON pl.id=s.plan_id WHERE s.deleted_at IS NULL AND ";
        $jobs = [
            ['trial', $n['trial_on'], "s.status='trial' AND s.rem_trial=1 AND s.trial_ends_at IS NOT NULL AND DATEDIFF(DATE(s.trial_ends_at),CURDATE()) BETWEEN 0 AND " . (int)$n['trial_days_before'], 'trial_ends_at'],
            ['payment', $n['payment_on'], "s.status='active' AND s.rem_payment=1 AND s.period_end IS NOT NULL AND DATEDIFF(DATE(s.period_end),CURDATE()) BETWEEN 0 AND " . (int)$n['payment_days_before'], 'period_end'],
            ['overdue', $n['overdue_on'], "s.status IN ('active','pending_payment') AND s.rem_overdue=1 AND s.period_end IS NOT NULL AND DATEDIFF(CURDATE(),DATE(s.period_end)) >= " . (int)$n['overdue_days_after'], 'period_end'],
        ];
        $sent = 0;
        foreach ($jobs as [$type, $on, $where, $col]) {
            if (!$on) continue;
            foreach ($this->db->query($base . $where)->fetchAll() as $s) {
                if (!$this->claim((int)$s['id'], $type, substr($s[$col], 0, 10))) continue;
                $this->send($s, $type); $sent++;
                if ($type === 'overdue' && $s['status'] === 'active') $this->db->prepare("UPDATE subscriptions SET status='pending_payment' WHERE id=?")->execute([$s['id']]);
            }
        }
        if ($sent) Audit::log('notification.run', "$sent reminder email(s) sent");
        return $sent;
    }
    public function sendNow(int $id): string {
        $q = $this->db->prepare("SELECT s.*, pl.name plan_name FROM subscriptions s JOIN plans pl ON pl.id=s.plan_id WHERE s.id=? AND s.deleted_at IS NULL");
        $q->execute([$id]);
        $s = $q->fetch() ?: throw new \RuntimeException('Subscription not found.');
        $type = match (true) {
            $s['status'] === 'trial' => 'trial',
            $s['status'] === 'active' && $s['period_end'] && strtotime($s['period_end']) > time() => 'payment',
            in_array($s['status'], ['active', 'pending_payment'], true) => 'overdue',
            default => throw new \RuntimeException('No reminder applies to an inactive subscription.'),
        };
        if ($type !== 'trial' && !$s['period_end'] && $type === 'payment') throw new \RuntimeException('No plan end date yet.');
        if ($type === 'overdue' && !$s['period_end']) $s['period_end'] = date('Y-m-d');
        if (!$this->claim($id, $type, date('Y-m-d'))) return 'A reminder was already sent today.';
        $this->send($s, $type);
        Audit::log('notification.manual', "$type reminder sent to {$s['subscriber_name']} ({$s['subscriber_id']})");
        return ucfirst($type) . ' reminder sent to ' . $s['email'];
    }
}
