<?php
if (PHP_SAPI !== 'cli') exit('CLI only');
require __DIR__.'/../app/bootstrap.php';
print_r((new App\ChurnService())->run());
