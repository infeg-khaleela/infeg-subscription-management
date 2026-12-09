<?php
if (PHP_SAPI !== 'cli') exit('CLI only');
require __DIR__.'/../app/bootstrap.php';
echo 'Expired trials: '.(new App\SubscriptionService())->expireTrials()."\n";
echo 'Reminders sent: '.(new App\NotificationService())->run()."\n";
