<?php
// Your client software POSTs usage here: {"key":"LICENSE-KEY","date":"2026-12-03","sessions":3,"minutes":45}
require __DIR__.'/../../app/bootstrap.php';
header('Content-Type: application/json');
$in = json_decode(file_get_contents('php://input'), true) ?? [];
$db = App\Database::pdo();
$s = $db->prepare('SELECT id FROM subscriptions WHERE license_key=? AND deleted_at IS NULL'); $s->execute([substr((string)($in['key'] ?? ''), 0, 32)]);
$id = $s->fetchColumn(); $d = \DateTime::createFromFormat('Y-m-d', (string)($in['date'] ?? date('Y-m-d')));
if (!$id || !$d) { http_response_code(422); echo json_encode(['ok' => false]); exit; }
$db->prepare('INSERT INTO activity_log (subscription_id,activity_date,sessions,minutes) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE sessions=sessions+VALUES(sessions), minutes=minutes+VALUES(minutes)')
   ->execute([$id, $d->format('Y-m-d'), max(0, (int)($in['sessions'] ?? 1)), max(0, (int)($in['minutes'] ?? 0))]);
echo json_encode(['ok' => true]);
