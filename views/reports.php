<form method="get" class="card mb-5 flex flex-wrap items-end gap-3 p-4">
<label class="text-sm">Report<select name="type" class="inp"><?php foreach (App\ReportService::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $k === $type ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
<label class="text-sm">From<input type="date" name="from" value="<?= e($from) ?>" class="inp"></label><label class="text-sm">To<input type="date" name="to" value="<?= e($to) ?>" class="inp"></label>
<button name="page" value="reports" class="btn"><?= icon('eye') ?>Preview</button><button name="page" value="report_download" class="btn btn-p"><?= icon('download') ?>Download CSV</button></form>
<?php if ($preview): [$t, $head, $rows] = $preview; ?>
<div class="card"><div class="border-b p-4"><h2 class="font-semibold"><?= e($t) ?></h2><p class="text-sm text-slate-500"><?= count($rows) ?> rows<?= count($rows) > 200 ? ' (showing first 200; download for all)' : '' ?>. “Renewals” ignores the date range.</p></div>
<div class="overflow-x-auto"><table class="tbl whitespace-nowrap"><thead class="bg-sky-50 text-slate-600"><tr><?php foreach ($head as $h): ?><th class="th"><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach (array_slice($rows, 0, 200) as $r): ?><tr class="border-t"><?php foreach ($r as $v): ?><td class="td"><?= e((string)$v) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="<?= count($head) ?>" class="p-8 text-center text-slate-500">No data for this selection.</td></tr><?php endif; ?></tbody></table></div></div>
<?php else: ?><div class="card border-dashed p-10 text-center text-sm text-slate-500">Choose a report and date range, then preview it or download it as a CSV that opens in Excel.</div><?php endif; ?>
