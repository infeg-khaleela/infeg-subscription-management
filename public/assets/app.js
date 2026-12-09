const csrf = document.body.dataset.csrf, root = document.documentElement;
const rules = {
  required: v => v.trim() !== '' || 'This field is required.',
  email: v => !v || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) || 'Enter a valid email address.',
  phone: v => !v || /^[+]?[0-9\s-]{10,15}$/.test(v) || 'Enter a valid phone number.',
  int: v => !v || /^[1-9][0-9]*$/.test(v) || 'Enter a whole number greater than 0.',
  amount: v => v === '' || (!isNaN(v) && Number(v) >= 0) || 'Enter 0 or a positive amount.',
  number: v => !v || (!isNaN(v) && Number(v) > 0) || 'Enter a number greater than 0.',
  gstin: v => !v || /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/i.test(v) || 'Enter a valid 15-character GSTIN.',
  min: (v, n) => !v || v.length >= +n || `Use at least ${n} characters.`,
  match: (v, n, el) => v === el.form.elements[n].value || 'Passwords do not match.',
  file: (v, _, el) => !el.files[0] || (el.files[0].size <= 2097152 && /^image\/(png|jpeg|webp)$/.test(el.files[0].type)) || 'Use a PNG, JPG or WebP under 2 MB.',
};
const check = el => { for (const r of (el.dataset.rules || '').split('|').filter(Boolean)) { const [n, a] = r.split(':'); const x = rules[n](el.value, a, el); if (x !== true) return x; } return true; };
function show(el, msg) {
  let m = el.parentElement.querySelector('.err');
  if (msg === true) { m?.remove(); el.classList.remove('border-red-500'); return; }
  if (!m) { m = document.createElement('p'); m.className = 'err mt-1 text-xs text-red-600'; el.after(m); }
  m.textContent = msg; el.classList.add('border-red-500');
}
document.querySelectorAll('.js-form').forEach(f => {
  const fields = [...f.querySelectorAll('[data-rules]')];
  fields.forEach(el => el.addEventListener('blur', () => show(el, check(el))));
  f.addEventListener('submit', ev => {
    if (f.dataset.busy) { ev.preventDefault(); return; }          // already sending: ignore extra clicks
    let bad = null; fields.forEach(el => { const r = check(el); show(el, r); if (r !== true && !bad) bad = el; });
    if (bad) { ev.preventDefault(); bad.focus(); return; }
    f.dataset.busy = 1;
    f.querySelectorAll('button:not([data-close])').forEach(b => { b.disabled = true; if (b.classList.contains('btn-p')) b.textContent = 'Saving…'; });
  });
});
const post = body => fetch('index.php?page=api', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf }, body: JSON.stringify(body) }).then(r => { if (r.status === 401) location.href = 'index.php?page=login&expired=1'; return r.json(); });
addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
// Sign out after 5 minutes without activity (the server enforces the same limit)
if (document.body.dataset.auth) {
  let idle; const arm = () => { clearTimeout(idle); idle = setTimeout(() => location.href = 'index.php?page=logout&expired=1', 300000); };
  ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(ev => addEventListener(ev, arm, { passive: true })); arm();
}
const toast = (icon, title) => Swal.fire({ toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 2800 });

// Sidebar: collapse to icons on desktop, slide-in drawer on mobile
const mq = matchMedia('(min-width:768px)');
document.getElementById('sideToggle')?.addEventListener('click', () => {
  if (mq.matches) { const min = root.dataset.side === 'min'; min ? delete root.dataset.side : root.dataset.side = 'min'; localStorage.setItem('side', min ? 'full' : 'min'); }
  else document.body.toggleAttribute('data-drawer');
});
document.getElementById('scrim')?.addEventListener('click', () => document.body.removeAttribute('data-drawer'));

// Login: remember username
const lf = document.getElementById('loginForm');
if (lf) { const u = lf.elements.username; u.value = localStorage.getItem('u') || ''; lf.elements.remember.checked = !!u.value;
  lf.addEventListener('submit', () => lf.elements.remember.checked ? localStorage.setItem('u', u.value) : localStorage.removeItem('u')); }

// Add / edit modals
const fillPlans = (appSel, planSel, selected) => {
  const plans = JSON.parse(planSel.dataset.plans).filter(p => p.app == appSel.value);
  planSel.replaceChildren(new Option(appSel.value ? (plans.length ? 'Select plan' : 'No plans for this application') : 'Select an application first', ''), ...plans.map(p => new Option(p.label, p.id)));
  if (selected) planSel.value = selected;
};
document.querySelectorAll('select[data-plans]').forEach(ps => { const as = ps.form.elements.application_id; as.addEventListener('change', () => fillPlans(as, ps, '')); });
document.querySelectorAll('[data-open]').forEach(b => b.addEventListener('click', () => {
  const dlg = document.getElementById(b.dataset.open), f = dlg.querySelector('form');
  f.reset(); f.querySelectorAll('.err').forEach(x => x.remove()); f.querySelectorAll('.border-red-500').forEach(x => x.classList.remove('border-red-500'));
  const v = b.dataset.values ? JSON.parse(b.dataset.values) : {};
  f.elements.id.value = v.id || '';
  Object.entries(v).forEach(([k, x]) => { if (f.elements[k]) f.elements[k].value = x ?? ''; });
  dlg.querySelectorAll('[data-new-only]').forEach(x => x.hidden = !!v.id);
  { const ps = f.elements.plan_id; if (ps?.dataset.plans) fillPlans(f.elements.application_id, ps, v.plan_id); }
  f.elements.subscription_id?.dispatchEvent(new Event('change'));
  dlg.querySelector('.dlg-title').textContent = b.dataset.title;
  dlg.showModal();
}));
document.querySelectorAll('dialog [data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
const cs = document.getElementById('chargeSub');
cs?.addEventListener('change', ev => {
  const o = cs.selectedOptions[0];
  document.querySelectorAll('.pmCur').forEach(x => x.textContent = o?.dataset.cur || '');
  if (ev.isTrusted && o?.value) { const e = cs.form.elements; e.list.value = o.dataset.total; e.amount.value = o.dataset.total; e.months.value = o.dataset.months; }
});
document.addEventListener('submit', async ev => {
  const f = ev.target; if (!f.dataset.confirm) return;
  ev.preventDefault();
  const r = await Swal.fire({ title: 'Are you sure?', text: f.dataset.confirm, icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc2626', confirmButtonText: 'Delete' });
  if (r.isConfirmed) { f.removeAttribute('data-confirm'); f.submit(); }
});

// Filterable / paginated tables (dashboard, subscribers, billing)
document.querySelectorAll('table[data-filterable]').forEach(t => {
  const id = t.id, size = +t.dataset.pageSize || 0, rows = [...t.tBodies[0].rows].filter(r => r.dataset.q !== undefined);
  const ctrls = [...document.querySelectorAll(`.flt[data-table="${id}"]`)];
  const pager = document.querySelector(`.pager[data-for="${id}"]`), empty = document.querySelector(`[data-empty-for="${id}"]`);
  let page = 1;
  const match = r => ctrls.every(c => {
    const v = c.value, k = c.dataset.key, d = r.dataset; if (!v) return true;
    if (c.dataset.type === 'text') return (d[k] || '').includes(v.toLowerCase());
    if (c.dataset.type === 'datefrom') return (d[k] || '') >= v;
    if (c.dataset.type === 'period') return !!d.pstart && d.pstart <= v + '-31' && d.pend >= v + '-01';
    return d[k] === v;
  });
  const draw = () => {
    const hit = rows.filter(match), pages = size ? Math.max(1, Math.ceil(hit.length / size)) : 1;
    page = Math.min(page, pages); rows.forEach(r => r.hidden = true);
    (size ? hit.slice((page - 1) * size, page * size) : hit).forEach(r => r.hidden = false);
    if (empty) empty.hidden = hit.length > 0;
    if (pager) {
      pager.innerHTML = !hit.length ? '' : size ? `<span>Showing ${(page - 1) * size + 1}–${Math.min(page * size, hit.length)} of ${hit.length}</span><span class="flex gap-2"><button class="btn !py-1 prev" ${page < 2 ? 'disabled' : ''}>Previous</button><button class="btn !py-1 next" ${page >= pages ? 'disabled' : ''}>Next</button></span>` : `<span>${hit.length} entries</span>`;
      pager.querySelector('.prev')?.addEventListener('click', () => { page--; draw(); });
      pager.querySelector('.next')?.addEventListener('click', () => { page++; draw(); });
    }
  };
  ctrls.forEach(c => c.addEventListener('input', () => { page = 1; draw(); }));
  document.querySelectorAll(`.flt-reset[data-table="${id}"]`).forEach(b => b.addEventListener('click', () => { ctrls.forEach(c => c.value = ''); page = 1; draw(); }));
  t._rows = rows; t._redraw = draw; draw();
});
// Subscribers: active/inactive toggle and delete
const tbl = document.getElementById('subTable');
if (tbl) {
  const cls = { active: 'bg-emerald-100 text-emerald-800', inactive: 'bg-red-100 text-red-800' };
  tbl.addEventListener('change', async ev => {
    if (!ev.target.classList.contains('toggle')) return;
    const cb = ev.target, row = cb.closest('tr'), status = cb.checked ? 'active' : 'inactive';
    const res = await post({ action: 'toggle', id: row.dataset.id, status });
    if (!res.ok) { cb.checked = !cb.checked; return Swal.fire('Could not update', res.message, 'error'); }
    const b = row.querySelector('.badge'); b.className = 'badge rounded-full px-2 py-0.5 text-xs ' + cls[status]; b.textContent = status;
    const dateEl = row.querySelector(status === 'active' ? '.act' : '.inact'); if (dateEl) dateEl.textContent = res.data.date;
    row.dataset.act = status; tbl._redraw?.();
    toast('success', `Marked ${status}. Subscriber emailed.`);
  });
  tbl.addEventListener('click', async ev => {
    const btn = ev.target.closest('.del'); if (!btn) return;
    const row = btn.closest('tr');
    const ok = await Swal.fire({ title: 'Delete this subscriber?', text: `${btn.dataset.name} will be removed. Billing history is kept.`, icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc2626', confirmButtonText: 'Delete' });
    if (!ok.isConfirmed) return;
    const res = await post({ action: 'delete', id: row.dataset.id });
    if (res.ok) { const i = tbl._rows.indexOf(row); if (i > -1) tbl._rows.splice(i, 1); row.remove(); tbl._redraw?.(); toast('success', 'Subscriber deleted'); }
    else Swal.fire('Could not delete', res.message, 'error');
  });
}
// Notifications
document.addEventListener('click', ev => { const a = ev.target.closest('.wa-link'); if (a) post({ action: 'log_whatsapp', id: a.dataset.id }); });
document.querySelectorAll('.rem-flag').forEach(cb => cb.addEventListener('change', async () => {
  const res = await post({ action: 'reminder_flag', id: cb.closest('tr').dataset.id, type: cb.dataset.type, on: cb.checked ? 1 : 0 });
  if (!res.ok) { cb.checked = !cb.checked; Swal.fire('Could not update', res.message, 'error'); } else toast('success', 'Reminder preference saved');
}));
document.querySelectorAll('.send-now').forEach(b => b.addEventListener('click', async () => {
  b.disabled = true; const res = await post({ action: 'send_reminder', id: b.closest('tr').dataset.id }); b.disabled = false;
  res.ok ? toast('success', res.data) : Swal.fire('Not sent', res.message, 'info');
}));
