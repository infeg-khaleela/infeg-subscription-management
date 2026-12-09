<?php
namespace App;
final class ChurnService {
    private const META = __DIR__ . '/../storage/churn_meta.json';
    public function run(): array {
        $db = Database::pdo(); $cfg = require __DIR__.'/../config.php';
        $dir = __DIR__ . '/../storage'; if (!is_dir($dir)) mkdir($dir, 0755, true);
        $w = function (string $file, array $head, iterable $rows) use ($dir) { $o = fopen("$dir/$file", 'w'); fputcsv($o, $head); foreach ($rows as $r) fputcsv($o, $r); fclose($o); };
        $w('subs.csv', ['id', 'status', 'created_at', 'period_end', 'plan_amount', 'plan_months', 'paid_count'], $db->query("SELECT s.id, s.status, s.created_at, s.period_end, pl.amount_paise/100, pl.months, (SELECT COUNT(*) FROM charges c WHERE c.subscription_id=s.id AND c.status='paid') FROM subscriptions s JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id WHERE s.deleted_at IS NULL")->fetchAll(\PDO::FETCH_NUM));
        $w('activity.csv', ['subscription_id', 'date', 'sessions', 'minutes'], $db->query("SELECT subscription_id, activity_date, sessions, minutes FROM activity_log WHERE activity_date >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)")->fetchAll(\PDO::FETCH_NUM));
        $cmd = escapeshellarg($cfg['python'] ?? 'python') . ' ' . escapeshellarg(__DIR__ . '/../ml/churn.py') . ' ' . escapeshellarg("$dir/subs.csv") . ' ' . escapeshellarg("$dir/activity.csv") . ' ' . date('Y-m-d');
        $p = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) throw new \RuntimeException('Could not start Python. Set the correct path in config.php (key "python").');
        $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($p) !== 0) throw new \RuntimeException('Python failed: ' . mb_substr(trim($err) ?: 'unknown error', -300) . ' — make sure Python is installed and run: pip install pandas scikit-learn');
        $res = json_decode($out, true);
        if (!is_array($res) || !isset($res['scores'])) throw new \RuntimeException('Python returned an unexpected result: ' . mb_substr($out . $err, 0, 200));
        $db->beginTransaction();
        $db->exec('DELETE FROM churn_scores');
        $ins = $db->prepare('INSERT INTO churn_scores (subscription_id,risk,level,reasons,method,computed_at) VALUES (?,?,?,?,?,NOW())');
        foreach ($res['scores'] as $s) $ins->execute([$s['id'], $s['risk'], $s['risk'] >= 0.7 ? 'high' : ($s['risk'] >= 0.4 ? 'medium' : 'low'), json_encode($s['reasons']), $res['method']]);
        $db->commit();
        $meta = ['method' => $res['method'], 'auc' => $res['auc'], 'n_train' => $res['n_train'], 'at' => date('Y-m-d H:i')];
        file_put_contents(self::META, json_encode($meta));
        Audit::log('churn.run', "{$res['method']} on {$res['n_train']} subscriptions" . ($res['auc'] ? ", AUC {$res['auc']}" : ''));
        return $meta;
    }
    public function meta(): ?array { return is_file(self::META) ? json_decode(file_get_contents(self::META), true) : null; }
    public function scores(): array {
        return Database::pdo()->query("SELECT cs.*, s.subscriber_id, s.subscriber_name, ap.name app_name, s.phone, s.status, s.trial_ends_at, s.period_end, pl.name plan_name, (SELECT MAX(activity_date) FROM activity_log a WHERE a.subscription_id=s.id) last_active FROM churn_scores cs JOIN subscriptions s ON s.id=cs.subscription_id JOIN plans pl ON pl.id=s.plan_id JOIN applications ap ON ap.id=pl.application_id WHERE s.deleted_at IS NULL ORDER BY cs.risk DESC")->fetchAll();
    }
    /** CSV columns: subscriber_id,date,sessions,minutes */
    public function importCsv(string $path): int {
        $db = Database::pdo(); $ids = array_column($db->query('SELECT subscriber_id, id FROM subscriptions WHERE deleted_at IS NULL')->fetchAll(\PDO::FETCH_NUM), 1, 0);
        $f = fopen($path, 'r'); $head = array_map(fn($h) => strtolower(trim($h, " \xEF\xBB\xBF")), fgetcsv($f) ?: []);
        if (array_diff(['subscriber_id', 'date', 'sessions', 'minutes'], $head)) throw new \RuntimeException('CSV needs these columns: subscriber_id, date, sessions, minutes.');
        $up = $db->prepare('INSERT INTO activity_log (subscription_id,activity_date,sessions,minutes) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE sessions=VALUES(sessions), minutes=VALUES(minutes)');
        $n = 0;
        while (($r = fgetcsv($f)) !== false) {
            $r = array_combine($head, array_pad($r, count($head), '')); $d = \DateTime::createFromFormat('Y-m-d', trim($r['date']));
            if (!isset($ids[trim($r['subscriber_id'])]) || !$d) continue;
            $up->execute([$ids[trim($r['subscriber_id'])], $d->format('Y-m-d'), max(0, (int)$r['sessions']), max(0, (int)$r['minutes'])]); $n++;
        }
        fclose($f); Audit::log('churn.import', "$n activity rows imported");
        return $n;
    }
}
