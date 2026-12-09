<?php $nav = ['dashboard' => ['Dashboard', 'dashboard'], 'applications' => ['Applications', 'grid'], 'subscribers' => ['Subscribers', 'users'], 'billing' => ['Billing', 'receipt'], 'sales' => ['Sales', 'chart'], 'reports' => ['Reports', 'file'], 'churn' => ['Churn risk', 'activity'], 'notifications' => ['Notifications', 'bell'], 'audit' => ['Audit log', 'history'], 'settings' => ['Settings', 'settings']]; ?>
<!doctype html><html lang="en"><head><?php require __DIR__.'/_head.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script></head>
<body class="bg-[#f2f7fa] font-sans text-slate-800 antialiased" data-csrf="<?= e(App\Auth::csrf()) ?>" data-auth="1">
<div id="scrim" class="fixed inset-0 z-30 bg-slate-900/40"></div>
<div class="flex min-h-screen">
<aside id="side" class="sticky top-0 flex h-screen shrink-0 flex-col overflow-hidden bg-ink text-slate-300">
<nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4 text-sm">
<?php foreach ($nav as $k => [$l, $i]): $on = $page === $k || ($page === 'report' && $k === 'subscribers') || ($page === 'plans' && $k === 'applications'); ?>
<a href="index.php?page=<?= $k ?>" title="<?= e($l) ?>" class="flex items-center gap-3 whitespace-nowrap rounded-md px-3 py-2.5 <?= $on ? 'bg-emerald-300 font-medium text-black' : 'hover:bg-white/10 hover:text-white' ?>"><?= icon($i, 'h-[18px] w-[18px] ' . ($on ? 'text-emerald-900' : 'text-slate-400')) ?><span class="lbl"><?= e($l) ?></span></a>
<?php endforeach; ?></nav>
<a href="index.php?page=logout" title="Sign out" class="m-3 flex items-center gap-3 whitespace-nowrap rounded-md px-3 py-2.5 text-sm hover:bg-white/5 hover:text-white"><?= icon('logout', 'h-[18px] w-[18px] text-slate-400') ?><span class="lbl">Sign out</span></a></aside>
<div class="min-w-0 flex-1">
<header class="flex items-center justify-between border-b bg-white px-4 py-2.5"><div class="flex min-w-0 items-center gap-3">
<button id="sideToggle" class="ico" aria-label="Show or hide menu"><?= icon('menu', 'h-5 w-5') ?></button>
<?php if ($org['company_logo']): ?><img src="<?= e(logo_url($org['company_logo'])) ?>" alt="" class="h-9 max-w-[140px] object-contain"><?php endif; ?>
<span class="hidden truncate text-xl font-bold tracking-tight sm:inline"><?= e($org['company_name']) ?></span><span class="hidden text-slate-300 sm:inline">|</span><h1 class="truncate text-base text-slate-600"><?= e($title) ?></h1></div>
<div class="flex items-center gap-3 text-sm text-slate-600"><span class="hidden sm:inline"><?= e(App\Auth::user()['name']) ?></span>
<span class="flex h-8 w-8 items-center justify-center rounded-full bg-black text-xs font-semibold text-emerald-300"><?= e(strtoupper(mb_substr(App\Auth::user()['name'], 0, 1))) ?></span></div></header>
<main class="p-4 sm:p-6">
<?php if (!empty($_SESSION['flash'])): [$t, $m] = $_SESSION['flash']; unset($_SESSION['flash']); ?>
<div class="mb-4 rounded-md border px-4 py-3 text-sm <?= $t === 'ok' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800' ?>"><?= e($m) ?></div><?php endif; ?>
<?= $content ?></main></div></div>
<script src="assets/app.js"></script></body></html>
