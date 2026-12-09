<!doctype html><html lang="en"><head><?php $title = 'Forgot password'; require __DIR__.'/_head.php'; ?></head>
<body class="flex min-h-screen items-center justify-center bg-[#0b0d0c] p-4 font-sans" data-csrf="<?= e(App\Auth::csrf()) ?>">
<div class="w-full max-w-sm rounded-lg bg-white p-8">
<div class="mb-3 text-center text-sm font-semibold uppercase tracking-wide text-emerald-700">Infeg Subscription Management Software</div>
<?php if (!empty($org['company_logo'])): ?><img src="<?= e(logo_url($org['company_logo'])) ?>" alt="" class="mx-auto mb-3 h-14 max-w-[180px] object-contain"><?php endif; ?>
<div class="mb-1 text-center text-2xl font-bold tracking-tight"><?= e($org['company_name']) ?></div>
<h1 class="mb-4 text-center text-xl font-semibold">Forgot password</h1>
<?php if (!empty($_SESSION['flash'])): [$t, $m] = $_SESSION['flash']; unset($_SESSION['flash']); ?><p class="mb-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-800"><?= e($m) ?></p><?php endif; ?>
<?php if ($error): ?><p class="mb-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700"><?= e($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="mb-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-800"><?= e($notice) ?></p><?php endif; ?>
<?php if ($devLink): ?><p class="mb-3 break-all rounded bg-amber-50 px-3 py-2 text-xs text-amber-800">Local mode: <a class="underline" href="<?= e($devLink) ?>">open reset link</a></p><?php endif; ?>
<form method="post" class="js-form space-y-4" novalidate><?= csrf_field() ?><p class="text-sm text-slate-500">Enter your username or account email and we’ll send a link to choose a new password.</p>
<?= field("ident", "Username or email", "required") ?><button class="btn btn-p w-full">Send reset link</button><a href="index.php?page=login" class="block text-center text-sm text-emerald-700 hover:underline">Back to sign in</a></form>
</div><script src="assets/app.js"></script></body></html>
