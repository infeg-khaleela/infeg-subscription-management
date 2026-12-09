<?php
require __DIR__.'/../../app/bootstrap.php';
header('Content-Type: application/json');
echo json_encode((new App\SubscriptionService())->verifyLicense(substr((string)($_GET['key'] ?? ''), 0, 32)));
