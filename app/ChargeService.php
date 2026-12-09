<?php
namespace App;
final class ChargeService {
    public function __construct(private Mailer $mailer = new Mailer()) {}
    public function record(int $subId, int $months, float $listRs, float $amtRs, string $mode, string $ref, string $status): string {
        if (!in_array($mode, ['upi', 'bank', 'cash', 'card', 'other'], true) || !in_array($status, ['paid', 'pending', 'failed'], true) || $months < 1 || $amtRs < 0) throw new \RuntimeException('Invalid charge details.');
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $s = $db->prepare("SELECT s.*, pl.name plan_name, pl.currency FROM subscriptions s JOIN plans pl ON pl.id=s.plan_id WHERE s.id=? AND s.deleted_at IS NULL FOR UPDATE");
            $s->execute([$subId]);
            $sub = $s->fetch() ?: throw new \RuntimeException('Subscription not found.');
            $dup = $db->prepare('SELECT 1 FROM charges WHERE subscription_id=? AND amount_paise=? AND months=? AND status=? AND charged_at > DATE_SUB(NOW(), INTERVAL 2 MINUTE)');
            $dup->execute([$subId, (int)round($amtRs * 100), $months, $status]);
            if ($dup->fetch()) throw new \RuntimeException('An identical charge was recorded a moment ago, so this one was not added again.');
            $list = (int)round($listRs * 100); $amt = (int)round($amtRs * 100);
            $start = $end = null;
            if ($status === 'paid') {
                $start = ($sub['status'] === 'active' && $sub['period_end'] && strtotime($sub['period_end']) > time()) ? $sub['period_end'] : date('Y-m-d H:i:s');
                $end = date('Y-m-d H:i:s', strtotime("$start +$months months"));
            }
            $order = 'ORD-' . strtoupper(bin2hex(random_bytes(4)));
            $db->prepare("INSERT INTO charges (subscription_id,order_id,status,months,list_paise,amount_paise,adjustment_paise,currency,period_start,period_end,mode,reference,charged_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())")
               ->execute([$subId, $order, $status, $months, $list, $amt, $list - $amt, $sub['currency'], $start, $end, $mode, $ref ?: null]);
            if ($status === 'paid') $db->prepare("UPDATE subscriptions SET status='active', activated_at=NOW(), period_start=?, period_end=? WHERE id=?")->execute([$start, $end, $subId]);
            $db->commit();
        } catch (\Throwable $t) { $db->rollBack(); throw $t; }
        $m = money($amt, $sub['currency']);
        Audit::log('charge.' . $status, "$order $m — {$sub['subscriber_id']} {$sub['subscriber_name']}");
        if ($status === 'paid') { $this->mailer->send($sub['email'], "Payment received — $order", "Hello {$sub['subscriber_name']},\n\nWe received $m for {$sub['plan_name']}. Order ID: $order. Valid until " . d($end) . '.', 'receipt', $subId);
            (new WhatsApp())->send($sub['phone'], "Payment received: $m for {$sub['plan_name']}. Order $order, valid until " . d($end) . '.', 'receipt', $subId); }
        return $order;
    }
}
