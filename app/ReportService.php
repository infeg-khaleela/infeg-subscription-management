<?php
namespace App;
final class ReportService {
    public const TYPES = ['subscribers' => 'Subscribers (full details)', 'charges' => 'Billing & charges', 'sales' => 'Monthly sales summary', 'plans' => 'Plan-wise performance', 'renewals' => 'Renewals & overdue'];
    private static function m($v): string { return number_format(((int)$v) / 100, 2, '.', ''); }
    public static function build(string $type, string $from, string $to): array {
        $db = Database::pdo(); $p = [$from, $to];
        switch ($type) {
            case 'subscribers':
                $st = $db->prepare("SELECT s.*, ap.name app_name, pl.name pn, pl.currency, pl.amount_paise, pl.qty, pl.months FROM subscriptions s JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id WHERE s.deleted_at IS NULL AND DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.id"); $st->execute($p);
                $rows = array_map(fn($s) => [$s['subscriber_id'], $s['app_name'], $s['site_id'], $s['subscriber_name'], $s['subscriber_address'], $s['email'], $s['phone'], $s['pn'], $s['currency'], self::m($s['amount_paise']), $s['qty'], self::m($s['amount_paise'] * $s['qty']), $s['months'], $s['status'], $s['trial_ends_at'], $s['period_start'], $s['period_end'], $s['activated_at'], $s['inactivated_at'], $s['license_key'], $s['created_at']], $st->fetchAll());
                return ['Subscribers', ['Subscriber ID', 'Application', 'Site ID', 'Subscriber', 'Address', 'Email', 'Phone', 'Plan', 'Currency', 'Amount', 'Qty', 'Total', 'Months', 'Status', 'Trial ends', 'Period start', 'Period end', 'Activated', 'Inactivated', 'License key', 'Created'], $rows];
            case 'charges':
                $st = $db->prepare("SELECT c.*, s.subscriber_id, ap.name app_name, s.subscriber_name, pl.name pn FROM charges c JOIN subscriptions s ON s.id=c.subscription_id JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id WHERE DATE(c.charged_at) BETWEEN ? AND ? ORDER BY c.charged_at"); $st->execute($p);
                $rows = array_map(fn($c) => [$c['charged_at'], $c['order_id'], $c['subscriber_id'], $c['app_name'], $c['subscriber_name'], $c['pn'], $c['status'], $c['currency'], self::m($c['list_paise']), self::m($c['amount_paise']), self::m($c['adjustment_paise']), $c['months'], $c['period_start'], $c['period_end'], $c['mode'], $c['reference']], $st->fetchAll());
                return ['Billing & charges', ['Date', 'Order ID', 'Subscriber ID', 'Application', 'Subscriber', 'Plan', 'Status', 'Currency', 'List amount', 'Amount', 'Adjustment', 'Months', 'Period start', 'Period end', 'Mode', 'Reference'], $rows];
            case 'sales':
                $st = $db->prepare("SELECT DATE_FORMAT(charged_at,'%Y-%m') m, currency, COUNT(*) n, SUM(amount_paise) t FROM charges WHERE status='paid' AND DATE(charged_at) BETWEEN ? AND ? GROUP BY m, currency ORDER BY m, currency"); $st->execute($p);
                return ['Monthly sales', ['Month', 'Currency', 'Paid charges', 'Total', 'Average'], array_map(fn($r) => [$r['m'], $r['currency'], $r['n'], self::m($r['t']), self::m($r['t'] / $r['n'])], $st->fetchAll())];
            case 'plans':
                $rows = $db->query("SELECT pl.*, ap.name app_name, (SELECT COUNT(*) FROM subscriptions s WHERE s.plan_id=pl.id AND s.deleted_at IS NULL) subs, (SELECT COUNT(*) FROM subscriptions s WHERE s.plan_id=pl.id AND s.status='active' AND s.deleted_at IS NULL) act, (SELECT COALESCE(SUM(c.amount_paise),0) FROM charges c JOIN subscriptions s ON s.id=c.subscription_id WHERE s.plan_id=pl.id AND c.status='paid') rev FROM plans pl JOIN applications ap ON ap.id=pl.application_id WHERE pl.deleted_at IS NULL ORDER BY ap.name, pl.name")->fetchAll();
                return ['Plan-wise performance', ['Application', 'Plan', 'Currency', 'Amount', 'Qty', 'Months', 'Subscribers', 'Active', 'Revenue collected'], array_map(fn($r) => [$r['app_name'], $r['name'], $r['currency'], self::m($r['amount_paise']), $r['qty'], $r['months'], $r['subs'], $r['act'], self::m($r['rev'])], $rows)];
            default:
                $rows = $db->query("SELECT s.*, ap.name app_name, pl.name pn, IF(s.status='trial', s.trial_ends_at, s.period_end) due FROM subscriptions s JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id WHERE s.deleted_at IS NULL AND s.status IN ('trial','active','pending_payment') HAVING due IS NOT NULL AND DATEDIFF(DATE(due), CURDATE()) <= 30 ORDER BY due")->fetchAll();
                return ['Renewals & overdue (next 30 days and past due)', ['Subscriber ID', 'Application', 'Subscriber', 'Email', 'Plan', 'Status', 'Due date', 'Days left (negative = overdue)'], array_map(fn($r) => [$r['subscriber_id'], $r['app_name'], $r['subscriber_name'], $r['email'], $r['pn'], $r['status'], substr($r['due'], 0, 10), (int)((strtotime(substr($r['due'], 0, 10)) - strtotime(date('Y-m-d'))) / 86400)], $rows)];
        }
    }
}
