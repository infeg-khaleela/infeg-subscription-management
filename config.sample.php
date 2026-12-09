<?php // SAMPLE ONLY — the app reads config.php. Copy this to config.php on the server and edit.
return [
    'production' => true,            // hides PHP errors from visitors and logs them to storage/php-errors.log
    'db' => ['dsn' => 'mysql:host=localhost;dbname=YOUR_DB;charset=utf8mb4', 'user' => 'YOUR_DB_USER', 'pass' => 'YOUR_DB_PASSWORD'],
    'trial_days' => 14,
    'dev_show_links' => false,       // keep FALSE on a live server
    'python' => '/var/www/infeg-billing/venv/bin/python',   // Windows: 'C:\\Python312\\python.exe'  (see DEPLOY.md)
    'smtp' => ['host' => 'smtp.gmail.com', 'port' => 465, 'secure' => 'ssl', 'user' => 'you@gmail.com', 'pass' => 'your-16-char-app-password', 'from' => 'you@gmail.com', 'verify_ssl' => true],
    // Optional WhatsApp Business Cloud API (Meta):
    // 'whatsapp' => ['token' => 'EAAG...', 'phone_number_id' => '1234567890', 'country_code' => '91', 'template' => ['name' => 'billing_update', 'lang' => 'en']],
];
