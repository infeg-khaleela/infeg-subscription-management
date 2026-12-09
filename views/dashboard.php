<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
<?php foreach ([['Subscriptions', $k['subs']], ['New clients (30 days)', $k['new30']], ['Active', $k['active']], ['Pending payment', $k['pending']], ['Revenue collected', moneyList($k['revenue'])], ['Monthly recurring', moneyList($k['mrr'])]] as $i => [$l, $v]): ?>
<div class="card border-t-4 <?= $i === 1 ? 'border-t-emerald-300' : 'border-t-sky-200' ?> p-4"><div class="text-sm text-slate-500"><?= $l ?></div><div class="mt-1 text-2xl font-semibold"><?= $v ?></div></div><?php endforeach; ?></div>
<div class="mb-6 grid gap-4 lg:grid-cols-3">
<div class="card p-4 lg:col-span-2"><h2 class="mb-3 font-semibold">New clients added</h2><div class="h-60"><canvas id="newChart"></canvas></div></div>
<div class="card p-4"><h2 class="mb-3 font-semibold">Recently added</h2><ul class="space-y-3 text-sm"><?php foreach (array_slice($subs, 0, 5) as $s): ?>
<li class="flex items-center justify-between gap-2"><a class="min-w-0 truncate font-medium text-emerald-700 hover:underline" href="index.php?page=report&id=<?= (int)$s['id'] ?>"><?= e($s['subscriber_name']) ?><span class="block truncate text-xs font-normal text-slate-500"><?= e($s['app_name']) ?></span></a><span class="shrink-0 text-xs text-slate-500"><?= d($s['created_at']) ?></span></li><?php endforeach; ?>
<?php if (!$subs): ?><li class="text-slate-500">No clients yet.</li><?php endif; ?></ul></div></div>
<div class="card"><div class="flex flex-wrap items-end gap-3 border-b p-4">
<label class="text-sm">Application<select class="inp flt" data-table="subTable" data-key="app"><option value="">All applications</option><?php foreach ($apps as $a): ?><option><?= e($a['name']) ?></option><?php endforeach; ?></select></label>
<label class="text-sm">Search<input class="inp flt" data-table="subTable" data-key="q" data-type="text" placeholder="Name or ID"></label>
<label class="text-sm">Started on or after<input type="date" class="inp flt" data-table="subTable" data-key="date" data-type="datefrom"></label>
<button class="btn flt-reset" data-table="subTable">Clear filters</button>
<a href="index.php?page=subscribers" class="btn btn-p ml-auto"><?= icon('plus') ?>Add subscriber</a></div>
<div class="overflow-x-auto"><table class="tbl" id="subTable" data-filterable><thead class="bg-sky-50 text-slate-600"><tr><th class="th">Subscriber</th><th class="th">Application / site</th><th class="th">Plan</th><th class="th">Started</th><th class="th">Next bill</th><th class="th">Active / inactive on</th><th class="th">Status</th><th class="th"></th></tr></thead><tbody>
<?php foreach ($subs as $s): ?>
<tr class="border-t" data-id="<?= (int)$s['id'] ?>" data-app="<?= e($s['app_name']) ?>" data-q="<?= e(strtolower($s['subscriber_name'] . ' ' . $s['subscriber_id'])) ?>" data-date="<?= e(substr($s['period_start'], 0, 10)) ?>">
<td class="td"><a class="font-medium text-emerald-700 hover:underline" href="index.php?page=report&id=<?= (int)$s['id'] ?>"><?= e($s['subscriber_name']) ?></a><div class="text-xs text-slate-500"><?= e($s['subscriber_id']) ?></div></td>
<td class="td"><?= e($s['app_name']) ?><div class="text-xs text-slate-500">Site <?= e($s['site_id']) ?></div></td><td class="td"><?= e($s['plan_name']) ?><div class="text-xs text-slate-500"><?= money((int)$s['total_paise'], $s['currency']) ?></div></td>
<td class="td"><?= d($s['period_start']) ?></td><td class="td"><?= next_bill($s) ?></td>
<td class="td text-xs"><div>Active: <span class="act"><?= d($s['activated_at']) ?></span></div><div>Inactive: <span class="inact"><?= d($s['inactivated_at']) ?></span></div></td>
<td class="td"><label class="flex items-center gap-2"><input type="checkbox" class="toggle h-4 w-4 accent-emerald-500" <?= $s['status'] === 'active' ? 'checked' : '' ?>><?= badge($s['status']) ?></label></td>
<td class="td text-right"><button title="Delete" class="del ico hover:!text-red-600" data-name="<?= e($s['subscriber_name']) ?>"><?= icon('trash') ?></button></td></tr><?php endforeach; ?></tbody></table>
<p data-empty-for="subTable" <?= $subs ? 'hidden' : '' ?> class="p-6 text-center text-sm text-slate-500"><?= $subs ? 'No subscribers match these filters.' : 'No subscribers yet. Create an application and plan, then add your first subscriber.' ?></p></div></div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script><script>
new Chart(document.getElementById('newChart'),{type:'bar',data:{labels:<?= json_encode(array_map(fn($m) => date('M y', strtotime("$m-01")), array_keys($newClients))) ?>,datasets:[{label:'New clients',data:<?= json_encode(array_values($newClients)) ?>,backgroundColor:'#6ee7b7',borderColor:'#10b981',borderWidth:1,borderRadius:4}]},
options:{maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0}}}}});
</script>
