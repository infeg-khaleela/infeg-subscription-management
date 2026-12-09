<!doctype html><html lang="en"><head><?php $title = 'Sign in'; require __DIR__.'/_head.php'; ?></head>
<body class="flex min-h-screen items-center justify-center bg-[#0b0d0c] p-4 font-sans" data-csrf="<?= e(App\Auth::csrf()) ?>">
<div class="w-full max-w-sm rounded-lg bg-white p-8">
<div class="mb-3 text-center text-sm font-semibold uppercase tracking-wide text-emerald-700">Infeg Subscription Management Software</div>
<?php if (!empty($org['company_logo'])): ?><img src="<?= e(logo_url($org['company_logo'])) ?>" alt="" class="mx-auto mb-3 h-14 max-w-[180px] object-contain"><?php endif; ?>
<div class="mb-1 text-center text-2xl font-bold tracking-tight"><?= e($org['company_name']) ?></div>
<h1 class="mb-4 text-center text-xl font-semibold">Sign in</h1>
<?php if (!empty($_SESSION['flash'])): [$t, $m] = $_SESSION['flash']; unset($_SESSION['flash']); ?><p class="mb-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-800"><?= e($m) ?></p><?php endif; ?>
<?php if ($error): ?><p class="mb-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700"><?= e($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="mb-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-800"><?= e($notice) ?></p><?php endif; ?>
<form method="post" id="loginForm" class="js-form space-y-4" novalidate><?= csrf_field() ?>
<?= field("username", "Username", "required", "text", "autocomplete=\"username\"") ?><?= field("password", "Password", "required", "password", "autocomplete=\"current-password\"") ?>
<div class="flex items-center justify-between text-sm"><label class="flex items-center gap-2"><input type="checkbox" name="remember" class="accent-emerald-500"> Remember username</label><a href="index.php?page=forgot" class="text-emerald-700 hover:underline">Forgot password?</a></div>
<button class="btn btn-p w-full">Sign in</button></form>
</div><script src="assets/app.js"></script></body></html>
