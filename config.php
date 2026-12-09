<?php
return [
    'db' => ['dsn' => 'mysql:host=127.0.0.1;dbname=infeg_billing;charset=utf8mb4', 'user' => 'root', 'pass' => '123'],
    'trial_days' => 14,
    'dev_show_links' => true,           // local only: shows the password-reset link on screen
    'python' => 'python',               // or full path, e.g. 'C:\\Python312\\python.exe'
    'smtp' => ['host' => 'smtp.gmail.com', 'port' => 587, 'secure' => 'tls', 'user' => 'infeg.email@gmail.com', 'pass' => 'ercf uyas yrcy kthh', 'from' => 'infeg.email@gmail.com',
               'verify_ssl' => true], 
    // Optional WhatsApp Business Cloud API (Meta). Leave out to use the click-to-chat buttons only.
    // 'whatsapp' => ['token' => 'EAAG...', 'phone_number_id' => '1234567890', 'country_code' => '91', 'template' => ['name' => 'billing_update', 'lang' => 'en']],
];
