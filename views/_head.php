<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title ?? 'Sign in') ?> · <?= e($org['company_name']) ?></title>
<script>if(localStorage.getItem('side')==='min')document.documentElement.dataset.side='min'</script>
<script src="https://cdn.tailwindcss.com/3.4.17"></script>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script>tailwind.config={theme:{extend:{fontFamily:{sans:['IBM Plex Sans','system-ui','sans-serif']},colors:{ink:'#0b0d0c'}}}}</script>
<style type="text/tailwindcss">
@layer components{
.inp{@apply mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-400 focus:outline-none focus:ring-2 focus:ring-emerald-200}
.btn{@apply inline-flex items-center justify-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium hover:bg-sky-50}
.btn-p{@apply border-emerald-400 bg-emerald-300 text-emerald-950 hover:bg-emerald-200}
.th{@apply p-3 text-left font-medium}.td{@apply p-3}.tbl{@apply w-full text-sm}.card{@apply rounded-lg border border-slate-200 bg-white shadow-sm}
.ico{@apply rounded p-2 text-slate-500 hover:bg-sky-50 hover:text-emerald-700}
}
html{font-size:17px}
#side{width:16rem;transition:width .25s ease,transform .25s ease}
html[data-side=min] #side{width:4.5rem}html[data-side=min] .lbl{display:none}html[data-side=min] #side a{justify-content:center}
#scrim{display:none}
@media(max-width:767px){#side{position:fixed;inset:0 auto 0 0;z-index:40;transform:translateX(-100%);width:16rem!important}
body[data-drawer] #side{transform:none}body[data-drawer] #scrim{display:block}html[data-side=min] .lbl{display:inline}}
</style>
