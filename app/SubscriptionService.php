<?php
namespace App;
use PDO;
final class SubscriptionService {
    private PDO $db;
    public function __construct(private Mailer $mailer = new Mailer()) { $this->db = Database::pdo(); }
    private function find(int $id): array {
        $s = $this->db->prepare("SELECT s.*, pl.name plan_name, pl.currency, pl.amount_paise, pl.qty, pl.months plan_months, ap.name app_name FROM subscriptions s JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id WHERE s.id=? AND s.deleted_at IS NULL");
        $s->execute([$id]);
        return $s->fetch() ?: throw new \RuntimeException('Subscription not found.');
    }
    public function welcome(int $id): bool {
        $s = $this->find($id);
        $ends = $s['status'] === 'trial' ? 'Your free trial ends on ' . d($s['trial_ends_at']) . '.' : ($s['status'] === 'active' ? 'Your plan is active.' : 'Your first payment is pending. We will confirm once it is received.');
        $ok = $this->mailer->send($s['email'], "Subscriber added — {$s['plan_name']}", "Hello {$s['subscriber_name']},\n\nYou have been added as a subscriber.\n\nSubscriber ID: {$s['subscriber_id']}\nApplication: {$s['app_name']}\nSite ID: {$s['site_id']}\nPlan: {$s['plan_name']} — " . money((int)$s['amount_paise'], $s['currency']) . " × {$s['qty']} for {$s['plan_months']} month(s)\nLicense key: {$s['license_key']}\n\n$ends", 'subscription_added', (int)$s['id']);
        (new WhatsApp())->send($s['phone'], "Subscription added: {$s['plan_name']}. Subscriber ID {$s['subscriber_id']}. $ends", 'subscription_added', (int)$s['id']);
        return $ok;
    }
    public function toggle(int $id, string $to): array {
        if (!in_array($to, ['active', 'inactive'], true)) throw new \RuntimeException('Invalid status.');
        $s = $this->find($id);
        $col = $to === 'active' ? 'activated_at' : 'inactivated_at';
        $this->db->prepare("UPDATE subscriptions SET status=?, $col=NOW() WHERE id=?")->execute([$to, $id]);
        Audit::log('subscription.' . $to, "{$s['subscriber_id']} {$s['subscriber_name']}: {$s['status']} → $to");
        $this->mailer->send($s['email'], "Your {$s['plan_name']} subscription is now $to", "Hello {$s['subscriber_name']},\n\nYour subscription (ID {$s['subscriber_id']}) is now $to as of " . date('d M Y H:i') . '.', 'status_change', (int)$s['id']);
        return ['status' => $to, 'date' => date('d M Y')];
    }
    public function delete(int $id): void {
        $s = $this->find($id);
        $this->db->prepare("UPDATE subscriptions SET deleted_at=NOW(), status='cancelled' WHERE id=?")->execute([$id]);
        Audit::log('subscription.delete', "{$s['subscriber_id']} {$s['subscriber_name']} ({$s['app_name']})");
    }
    public function expireTrials(): int {
        $rows = $this->db->query("SELECT s.id FROM subscriptions s WHERE s.status='trial' AND s.trial_ends_at<=NOW() AND s.deleted_at IS NULL")->fetchAll();
        foreach ($rows as $r) {
            $s = $this->find((int)$r['id']);
            $this->db->prepare("UPDATE subscriptions SET status='pending_payment' WHERE id=?")->execute([$s['id']]);
            $this->mailer->send($s['email'], "Your {$s['plan_name']} trial has ended", "Hello {$s['subscriber_name']},\n\nYour free trial has ended. Please complete payment to continue.", 'trial_ended', (int)$s['id']);
        }
        return count($rows);
    }
    public function verifyLicense(string $key): array {
        $s = $this->db->prepare("SELECT status, period_end, trial_ends_at FROM subscriptions WHERE license_key=? AND deleted_at IS NULL");
        $s->execute([$key]);
        $r = $s->fetch();
        if (!$r) return ['valid' => false, 'reason' => 'unknown_key'];
        $until = $r['status'] === 'trial' ? $r['trial_ends_at'] : $r['period_end'];
        return ['valid' => in_array($r['status'], ['active', 'trial'], true) && (!$until || strtotime($until) > time()), 'status' => $r['status'], 'valid_until' => $until];
    }
}
