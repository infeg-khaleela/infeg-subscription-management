<?php // Run once: php setup.php YourPassword you@example.com
require __DIR__.'/app/bootstrap.php';
$pw = $argv[1] ?? 'Admin@123'; $mail = $argv[2] ?? 'admin@infegtech.com';
App\Database::pdo()->prepare("INSERT INTO admins (role,username,email,password_hash,full_name) VALUES ('super_admin','superadmin',?,?,'Super Admin')")->execute([$mail, password_hash($pw, PASSWORD_BCRYPT)]);
echo "Super admin created: superadmin / $pw ($mail)\n";
