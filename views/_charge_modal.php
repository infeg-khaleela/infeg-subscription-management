<?= modal_open('chargeModal', 'add_charge', 'Add charge') ?>
<label class="block text-sm">Subscription<select name="subscription_id" id="chargeSub" data-rules="required" class="inp"><option value="">Select subscriber</option><?php foreach ($chargeSubs as $s): ?><option value="<?= (int)$s['id'] ?>" data-total="<?= $s['total_paise'] / 100 ?>" data-months="<?= (int)$s['plan_months'] ?>" data-cur="<?= e($s['currency']) ?>"><?= e($s['subscriber_name'] . ' - ' . $s['app_name']) ?></option><?php endforeach; ?></select></label>
<div class="grid grid-cols-2 gap-3"><?= field('months', 'Period (months)', 'required|int') ?>
<label class="block text-sm">Status<select name="status" class="inp"><option value="paid">Paid</option><option value="pending">Pending</option><option value="failed">Failed</option></select></label>
<?= field('list', 'List amount (<span class="pmCur"></span>)', 'required|amount') ?><?= field('amount', 'Amount received (<span class="pmCur"></span>)', 'required|amount') ?>
<label class="block text-sm">Mode<select name="mode" class="inp"><option value="upi">UPI</option><option value="bank">Bank transfer</option><option value="cash">Cash</option><option value="card">Card</option><option value="other">Other</option></select></label><?= field('reference', 'Reference no.') ?></div>
<p class="text-xs text-slate-500">A paid charge activates the subscription and extends the plan period.</p>
<?= modal_close('Save charge') ?>
