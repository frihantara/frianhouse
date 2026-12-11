<?php /* Gaya admin ala WordPress (premium), ramah iPhone / iPad / laptop. Dipakai semua halaman admin. Tab, pesan, tombol hapus, dan sheet konfirmasi ada di sini: jangan bikin ulang di halaman. */ ?>
<style>
/* ============ TOKEN ============ */
:root{
  --w-bg:#f4f5f8;--w-card:#fff;--w-ink:#101828;--w-ink2:#344054;--w-mut:#667085;--w-line:#d0d5dd;--w-soft:#eaecf0;--w-faint:#f9fafb;
  --w-blue:#3858e9;--w-blued:#2a45c4;--w-bluel:#eef2ff;--w-ring:rgba(56,88,233,.18);
  --w-red:#d92d20;--w-redd:#b42318;--w-green:#12b76a;--w-amber:#f79009;
  --w-r:14px;--w-r-sm:10px;
  --w-sh1:0 1px 2px rgba(16,24,40,.05);
  --w-sh2:0 1px 2px rgba(16,24,40,.06),0 1px 3px rgba(16,24,40,.08);
  --w-sh3:0 4px 8px -2px rgba(16,24,40,.08),0 12px 24px -4px rgba(16,24,40,.10);
  --w-font:-apple-system,BlinkMacSystemFont,"SF Pro Text","Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;
}
html{-webkit-text-size-adjust:100%}
body{background:var(--w-bg);-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale}
::selection{background:rgba(56,88,233,.18)}

.wpa{
  font-family:var(--w-font);color:var(--w-ink);font-size:14px;line-height:1.55;-webkit-text-size-adjust:100%;
  max-width:1180px;margin:0 auto;
  padding:28px max(24px,env(safe-area-inset-right)) calc(48px + env(safe-area-inset-bottom)) max(24px,env(safe-area-inset-left));
}
.wpa *,.wpa *::before,.wpa *::after{box-sizing:border-box}
.wpa [hidden],.wpa-sheet[hidden]{display:none!important}
.wpa a{color:var(--w-blue);text-decoration:none;-webkit-tap-highlight-color:transparent;transition:color .15s ease}
.wpa a:hover{color:var(--w-blued)}
.wpa :focus-visible,.wpa-sheet :focus-visible{outline:2px solid var(--w-blue);outline-offset:2px;border-radius:6px}

/* ============ JUDUL HALAMAN ============ */
.wpa-head{display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;margin:0 0 22px}
.wpa-h1{margin:0;font-size:26px;font-weight:700;letter-spacing:-.02em;line-height:1.25}
.wpa-sub{margin:2px 0 0;color:var(--w-mut);font-size:14px;flex-basis:100%}
.wpa-h2{margin:0;font-size:15px;font-weight:650;letter-spacing:-.005em;line-height:1.4}

/* ============ TOMBOL ============ */
.wpa-btn{
  display:inline-flex;align-items:center;justify-content:center;gap:8px;
  min-height:40px;padding:0 16px;border:1px solid var(--w-line);border-radius:var(--w-r-sm);
  background:#fff;color:var(--w-ink);font:inherit;font-size:14px;font-weight:600;line-height:1.2;white-space:nowrap;
  box-shadow:var(--w-sh1);text-decoration:none;cursor:pointer;touch-action:manipulation;-webkit-tap-highlight-color:transparent;
  transition:background .15s ease,border-color .15s ease,box-shadow .15s ease,transform .1s ease;
}
.wpa .wpa-btn{color:var(--w-ink2)}
.wpa-btn:hover{background:var(--w-faint);border-color:#98a2b3}
.wpa-btn:active{background:#f2f4f7;transform:scale(.985)}
.wpa-btn[disabled],.wpa-btn.is-disabled{opacity:.5;pointer-events:none}
.wpa-btn--primary,.wpa .wpa-btn--primary{
  background:var(--w-blue);border-color:var(--w-blue);color:#fff;
  box-shadow:0 1px 2px rgba(56,88,233,.35),inset 0 1px 0 rgba(255,255,255,.14);
}
.wpa-btn--primary:hover,.wpa .wpa-btn--primary:hover{background:var(--w-blued);border-color:var(--w-blued);color:#fff}
.wpa-btn--primary:active{background:#233aa3}
.wpa-btn--sm{min-height:34px;padding:0 12px;font-size:13px;border-radius:8px}
.wpa-btn--danger,.wpa .wpa-btn--danger{background:var(--w-red);border-color:var(--w-red);color:#fff;box-shadow:0 1px 2px rgba(217,45,32,.35)}
.wpa-btn--danger:hover,.wpa .wpa-btn--danger:hover{background:var(--w-redd);border-color:var(--w-redd);color:#fff}
.wpa-btn--block{width:100%}
/* Hapus versi lembut (untuk baris/kartu). Merah solid (--danger) khusus tombol konfirmasi di sheet. */
.wpa .wpa-btn--del{border-color:#fecdca;background:#fef3f2;color:var(--w-redd)}
.wpa .wpa-btn--del:hover{border-color:#fda29b;background:#fee4e2;color:var(--w-redd)}

/* ============ TAB SUB-HALAMAN ============ */
.wpa-tabs{display:flex;gap:8px;margin:0 0 16px}
.wpa .wpa-tab{
  flex:1;display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:8px 14px;
  border:1px solid var(--w-line);border-radius:var(--w-r-sm);background:#fff;color:var(--w-ink2);
  font:inherit;font-size:14px;font-weight:600;line-height:1.3;text-align:center;cursor:pointer;box-shadow:var(--w-sh1);
  touch-action:manipulation;-webkit-tap-highlight-color:transparent;transition:background .15s ease,border-color .15s ease,color .15s ease;
}
.wpa .wpa-tab:hover{background:var(--w-faint);color:var(--w-ink)}
.wpa .wpa-tab.is-active{background:var(--w-blue);border-color:var(--w-blue);color:#fff;box-shadow:0 1px 2px rgba(56,88,233,.35)}
.wpa-tabs--fit .wpa-tab{flex:0 0 auto;min-height:38px;font-size:13px}
.wpa-panel{display:none}
.wpa-panel.is-active{display:block}

/* ============ PESAN (FLASH) ============ */
.wpa-flash{margin:0 0 16px;padding:12px 16px;border:1px solid #abefc6;border-left:4px solid var(--w-green);border-radius:10px;background:#ecfdf3;color:#067647;font-size:14px}
.wpa-flash--err{border-color:#fecdca;border-left-color:var(--w-red);background:#fef3f2;color:var(--w-redd)}

/* ============ KOTAK / KARTU ============ */
.wpa-box{background:var(--w-card);border:1px solid var(--w-soft);border-radius:var(--w-r);box-shadow:var(--w-sh2);margin:0 0 20px;overflow:hidden}
.wpa-box__head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 12px;padding:15px 20px;border-bottom:1px solid var(--w-soft)}
.wpa-box__body{padding:20px}
.wpa-box__body--line{border-bottom:1px solid var(--w-soft);background:var(--w-faint)}
.wpa-welcome{border-color:#dbe3ff;background:linear-gradient(135deg,#f3f6ff 0%,#fff 62%);box-shadow:inset 4px 0 0 var(--w-blue),var(--w-sh2)}
.wpa-welcome .wpa-h1{font-size:24px}

/* ============ STATISTIK ============ */
.wpa-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin:0 0 20px}
.wpa-stat{
  position:relative;display:flex;align-items:center;justify-content:space-between;gap:12px;
  padding:18px 20px;background:var(--w-card);border:1px solid var(--w-soft);
  border-radius:var(--w-r);box-shadow:inset 4px 0 0 var(--c,var(--w-blue)),var(--w-sh2);color:var(--w-ink)!important;
  transition:transform .15s ease,box-shadow .15s ease;
}
.wpa-stat:active{background:var(--w-faint)}
.wpa-stat__num{font-size:34px;font-weight:700;letter-spacing:-.02em;line-height:1;font-variant-numeric:tabular-nums}
.wpa-stat__label{font-size:14px;font-weight:600;margin:0}
.wpa-stat__hint{display:block;color:var(--w-blue);font-size:13px;margin-top:2px}
.wpa-stat::after{content:"\203A";font-size:28px;color:#98a2b3;line-height:1;transition:transform .15s ease,color .15s ease}
.wpa-stat__text{flex:1;min-width:0}
.wpa-actions{display:flex;flex-wrap:wrap;gap:10px}

/* ============ FILTER STATUS (PIL) ============ */
.wpa-views{display:flex;gap:8px;padding:14px 20px;border-bottom:1px solid var(--w-soft);overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none}
.wpa-views::-webkit-scrollbar{display:none}
.wpa .wpa-views a{
  flex:0 0 auto;display:inline-flex;align-items:center;min-height:36px;padding:0 15px;border:1px solid transparent;border-radius:999px;
  background:#f2f4f7;color:var(--w-ink2);font-size:13px;font-weight:600;touch-action:manipulation;white-space:nowrap;
  transition:background .15s ease,color .15s ease;
}
.wpa .wpa-views a:hover{background:#e4e7ec;color:var(--w-ink)}
.wpa .wpa-views a[aria-current="page"]{background:var(--w-blue);border-color:var(--w-blue);color:#fff;box-shadow:0 1px 2px rgba(56,88,233,.35)}

/* ============ PENCARIAN ============ */
.wpa-search{display:flex;gap:10px;padding:14px 20px;border-bottom:1px solid var(--w-soft)}
.wpa-search input[type="search"]{
  flex:1;min-width:0;min-height:42px;padding:0 14px 0 40px;border:1px solid var(--w-line);border-radius:var(--w-r-sm);
  background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='18' height='18' viewBox='0 0 24 24' fill='none' stroke='%23667085' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='M21 21l-4.3-4.3'/%3E%3C/svg%3E") no-repeat 13px center;
  color:var(--w-ink);font:inherit;font-size:16px;-webkit-appearance:none;appearance:none;box-shadow:var(--w-sh1);
  transition:border-color .15s ease,box-shadow .15s ease;
}
.wpa-search input[type="search"]::-webkit-search-cancel-button{-webkit-appearance:none}
.wpa-search input[type="search"]:focus{outline:0;border-color:var(--w-blue);box-shadow:0 0 0 4px var(--w-ring)}
.wpa-head[id]{scroll-margin-top:12px}

/* ============ TABEL ============ */
.wpa-table{width:100%;border-collapse:collapse}
.wpa-table th{padding:11px 20px;text-align:left;font-size:12px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:var(--w-mut);border-bottom:1px solid var(--w-soft);background:var(--w-faint)}
.wpa-table td{padding:15px 20px;vertical-align:top;border-bottom:1px solid var(--w-soft)}
.wpa-table tbody tr{transition:background .12s ease}
.wpa-table tbody tr:last-child td{border-bottom:0}
.wpa-table .wpa-title{font-weight:600;font-size:14px;color:var(--w-ink)}
.wpa .wpa-table a.wpa-title{color:var(--w-ink)}
.wpa .wpa-table a.wpa-title:hover{color:var(--w-blue)}
.wpa-muted{color:var(--w-mut)}
.wpa-small{font-size:12px}
.wpa-vs{margin:0 6px;color:var(--w-mut);font-weight:400;font-size:12px}
.wpa-empty{padding:44px 20px!important;text-align:center;color:var(--w-mut)}
.wpa-empty .wpa-btn{margin-top:14px}
.wpa-media{display:flex;gap:14px;align-items:flex-start}
.wpa-media__body{flex:1;min-width:0}
.wpa-thumb{flex:0 0 56px;width:56px;height:56px;object-fit:cover;border:1px solid var(--w-soft);border-radius:10px;background:var(--w-faint)}

/* Row actions */
.wpa-ra{display:flex;flex-wrap:wrap;margin-top:5px;font-size:13px}
.wpa-ra a{font-weight:500}
.wpa-ra a+a::before{content:"";display:inline-block;width:1px;height:12px;background:var(--w-line);margin:0 10px;vertical-align:-1px}
.wpa .wpa-ra a.wpa-del{color:var(--w-redd)}
.wpa .wpa-ra a.wpa-del:hover{color:var(--w-red)}

/* ============ BADGE ============ */
.wpa-badge{display:inline-flex;align-items:center;gap:6px;padding:2px 10px;border-radius:999px;background:var(--w-bluel);color:var(--w-blued);font-size:12px;font-weight:600;line-height:1.6;white-space:nowrap}
.wpa-badge::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor;opacity:.85}
.wpa-badge--pub{background:#ecfdf3;color:#067647}
.wpa-badge--draft{background:#fffaeb;color:#b54708}
.wpa-badge--today{background:#fff4d6;color:#93370d}
.wpa-badge--done{background:#f2f4f7;color:#475467}
.wpa-badge--live{background:#fef3f2;color:var(--w-redd)}
.wpa-badge--live::before{width:7px;height:7px;background:var(--w-red);opacity:1;animation:wpaPulse 1.4s ease-in-out infinite}
@keyframes wpaPulse{50%{opacity:.25}}
.wpa-tag{display:inline-block;margin-left:6px;padding:1px 8px;border-radius:6px;background:var(--w-ink);color:#fff;font-size:11px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;vertical-align:middle}

/* ============ KARTU KLUB / PEMBALAP ============ */
.wpa-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;padding:20px}
.wpa-tile{position:relative;display:flex;gap:14px;padding:18px;border:1px solid var(--w-soft);border-radius:var(--w-r);background:#fff;overflow:hidden;box-shadow:var(--w-sh1);transition:box-shadow .15s ease,transform .15s ease}
.wpa-tile__band{position:absolute;left:0;top:0;right:0;height:4px}
.wpa-tile__img{flex:0 0 64px;width:64px;height:64px;object-fit:contain;border-radius:12px;background:var(--w-faint);border:1px solid var(--w-soft)}
.wpa-tile__img--photo{object-fit:cover;border-radius:50%}
.wpa-tile__info{flex:1;min-width:0}
.wpa-tile__name{margin:0;font-size:15px;font-weight:650;line-height:1.3}
.wpa-tile__meta{margin:2px 0 6px;font-size:13px;color:var(--w-mut)}
.wpa-tile__desc{margin:0 0 10px;font-size:13px}
.wpa-pill{display:inline-block;margin-right:6px;padding:0 9px;border-radius:999px;background:var(--w-ink);color:#fff;font-size:12px;font-weight:600;vertical-align:1px}

/* ============ SHEET KONFIRMASI HAPUS ============ */
.wpa-sheet{position:fixed;inset:0;z-index:99999;display:flex;align-items:flex-end;justify-content:center;font-family:var(--w-font)}
.wpa-sheet *{box-sizing:border-box}
.wpa-sheet__bg{position:absolute;inset:0;background:rgba(16,24,40,.55);-webkit-backdrop-filter:blur(4px);backdrop-filter:blur(4px);animation:wpaFade .18s ease}
.wpa-sheet__panel{
  position:relative;width:100%;max-width:440px;background:#fff;color:var(--w-ink);
  border-radius:22px 22px 0 0;padding:26px 18px calc(18px + env(safe-area-inset-bottom));
  display:flex;flex-direction:column;gap:10px;box-shadow:var(--w-sh3);animation:wpaUp .24s cubic-bezier(.2,.8,.2,1);
}
.wpa-sheet__panel::before{content:"";position:absolute;top:8px;left:50%;width:38px;height:4px;margin-left:-19px;border-radius:4px;background:#d0d5dd}
.wpa-sheet__panel h2{margin:0;font-size:18px;font-weight:650;text-align:center;letter-spacing:-.01em}
.wpa-sheet__panel p{margin:0 0 6px;text-align:center;color:var(--w-mut);font-size:14px;word-break:break-word}
.wpa-sheet .wpa-btn{min-height:50px;font-size:16px;border-radius:12px}
.wpa-sheet a.wpa-btn--danger{color:#fff}
@keyframes wpaFade{from{opacity:0}}
@keyframes wpaUp{from{transform:translateY(28px);opacity:0}}
@keyframes wpaPop{from{transform:scale(.96);opacity:0}}
@media (min-width:783px){
  .wpa-sheet{align-items:center}
  .wpa-sheet__panel{border-radius:18px;padding:24px 20px 20px;animation:wpaPop .18s ease}
  .wpa-sheet__panel::before{display:none}
}

/* ============ HOVER (hanya perangkat yang punya kursor) ============ */
@media (hover:hover) and (pointer:fine){
  .wpa-stat:hover{transform:translateY(-2px);box-shadow:inset 4px 0 0 var(--c,var(--w-blue)),var(--w-sh3)}
  .wpa-stat:hover::after{transform:translateX(3px);color:var(--w-blue)}
  .wpa-tile:hover{transform:translateY(-2px);box-shadow:var(--w-sh3)}
  .wpa-table tbody tr:hover{background:var(--w-faint)}
}

/* ============ LAYAR SENTUH (iPhone & iPad): target minimal 44px ============ */
@media (pointer:coarse){
  .wpa-btn{min-height:44px;font-size:15px}
  .wpa-btn--sm{min-height:40px}
  .wpa .wpa-views a{min-height:40px}
  .wpa-search input[type="search"]{min-height:46px}
  .wpa-ra a{padding:8px 0}
}

/* ============ TABLET (iPad portrait) ============ */
@media (max-width:1024px){
  .wpa{padding-left:max(20px,env(safe-area-inset-left));padding-right:max(20px,env(safe-area-inset-right))}
}

/* ============ PONSEL / iPHONE ============ */
@media (max-width:782px){
  .wpa{padding-top:18px;padding-left:max(16px,env(safe-area-inset-left));padding-right:max(16px,env(safe-area-inset-right))}
  .wpa-h1{font-size:24px}
  .wpa-box{border-radius:16px;margin-bottom:16px}
  .wpa-box__head{padding:14px 16px}
  .wpa-box__body{padding:16px}
  .wpa-head .wpa-btn{min-height:42px}
  .wpa-stats{grid-template-columns:1fr;gap:12px}
  .wpa-stat{padding:16px 18px}
  .wpa-views,.wpa-search{padding-left:16px;padding-right:16px}
  .wpa-grid{grid-template-columns:1fr;padding:14px}

  .wpa-table,.wpa-table tbody,.wpa-table tr,.wpa-table td{display:block;width:100%}
  .wpa-table thead{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
  .wpa-table tbody tr{background:#fff;padding:16px;border-bottom:1px solid var(--w-soft)}
  .wpa-table tbody tr:last-child{border-bottom:0}
  .wpa-table td{padding:3px 0;border:0}
  .wpa-table td[data-label]::before{content:attr(data-label);display:inline-block;min-width:78px;margin-right:8px;color:var(--w-mut);font-size:12px}
  .wpa-table .wpa-title{font-size:16px}
  .wpa-ra{display:flex;gap:8px;margin-top:12px}
  .wpa-ra a+a::before{content:none}
  .wpa-ra a{flex:1 1 0;min-width:0;display:flex;align-items:center;justify-content:center;min-height:44px;padding:0;border:1px solid var(--w-soft);border-radius:12px;background:#fff;font-size:15px;font-weight:600;box-shadow:var(--w-sh1)}
  .wpa .wpa-ra a.wpa-del{border-color:#fecdca;background:#fef3f2}
  .wpa-empty{padding:36px 12px!important}
}
@media (prefers-reduced-motion:reduce){
  .wpa *,.wpa-sheet *{transition:none!important}
  .wpa-sheet__bg,.wpa-sheet__panel,.wpa-badge--live::before{animation:none}
}
</style>
<style>
/* ===== Form & editor (ala WordPress) ===== */
.wpa-narrow{max-width:760px}
.wpa-editor{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:20px;align-items:start}
.wpa-editor__main,.wpa-editor__side{min-width:0}
.wpa-box__body>*:last-child{margin-bottom:0}
.wpa-box__foot{display:flex;justify-content:flex-end;gap:10px;padding:14px 20px;border-top:1px solid var(--w-soft);background:var(--w-faint)}
.wpa-field{margin:0 0 18px}
.wpa-row{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}
.wpa-row:last-child>.wpa-field{margin-bottom:0}
.wpa-label{display:block;margin:0 0 7px;font-size:13px;font-weight:600;color:var(--w-ink2)}
.wpa-label--accent{color:var(--w-redd)}
.wpa-input{
  display:block;width:100%;min-height:44px;padding:9px 14px;border:1px solid var(--w-line);border-radius:var(--w-r-sm);
  background:#fff;color:var(--w-ink);font:inherit;font-size:16px;line-height:1.4;box-shadow:var(--w-sh1);
  -webkit-appearance:none;appearance:none;transition:border-color .15s ease,box-shadow .15s ease;
}
.wpa-input::placeholder{color:#98a2b3}
.wpa-input:focus{border-color:var(--w-blue);box-shadow:0 0 0 4px var(--w-ring);outline:2px solid transparent}
textarea.wpa-input{min-height:96px;resize:vertical}
select.wpa-input{
  padding-right:38px;
  background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%23667085' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") no-repeat right 14px center;
}
input[type="datetime-local"].wpa-input{min-height:46px;min-width:0;max-width:100%;text-align:left}
input[type="datetime-local"].wpa-input::-webkit-date-and-time-value{text-align:left}
input[type="file"].wpa-input{padding:8px;font-size:14px;min-height:46px}
.wpa-input--title{font-size:24px;font-weight:700;letter-spacing:-.015em;padding:14px 16px}
.wpa-input--mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:15px}
.wpa-input--big{font-size:18px;font-weight:600}
.wpa-help{margin:7px 0 0;color:var(--w-mut);font-size:12.5px;line-height:1.5}
.wpa-check{display:flex;align-items:center;gap:12px;padding:13px 16px;border:1px solid var(--w-soft);border-radius:12px;background:#fff;cursor:pointer;margin:0 0 16px;-webkit-tap-highlight-color:transparent;transition:border-color .15s ease,background .15s ease}
.wpa-check:hover{border-color:var(--w-line)}
.wpa-check:has(input:checked){background:#f5f7ff;border-color:#c7d2fe}
.wpa-check input{width:22px;height:22px;flex:0 0 22px;margin:0;accent-color:var(--w-blue)}
.wpa-check strong{display:block;font-size:14px;font-weight:600}
.wpa-check small{display:block;color:var(--w-mut);font-size:12px;font-weight:400;line-height:1.4}
.wpa-stack{display:flex;flex-direction:column;gap:8px}
.wpa-cover{display:block;width:100%;height:160px;object-fit:cover;border:1px solid var(--w-soft);border-radius:12px;margin:0 0 14px;background:var(--w-faint)}
.wpa-notice{margin:0 0 16px;padding:12px 16px;border:1px solid #fecdca;border-left:4px solid var(--w-red);border-radius:10px;background:#fef3f2;color:#7a271a;font-size:14px}
.wpa-formbar{display:flex;justify-content:flex-end;gap:10px;margin:0 0 20px}
.wpa .is-hidden{display:none!important}
.wpa a.wpa-linkdel{color:var(--w-redd)}

/* ===== Quill ===== */
.wpa .ql-toolbar.ql-snow{border:0;border-bottom:1px solid var(--w-soft);background:var(--w-faint);font-family:inherit;padding:10px 14px;display:flex;flex-wrap:wrap;gap:2px 6px}
.wpa .ql-toolbar.ql-snow .ql-formats{margin-right:6px;display:inline-flex;align-items:center}
.wpa .ql-toolbar.ql-snow button{width:34px;height:34px;padding:6px;border-radius:8px;transition:background .12s ease}
.wpa .ql-toolbar.ql-snow button:hover,.wpa .ql-toolbar.ql-snow button.ql-active{background:var(--w-bluel)}
.wpa .ql-snow.ql-toolbar button:hover .ql-stroke,.wpa .ql-snow.ql-toolbar button.ql-active .ql-stroke{stroke:var(--w-blue)}
.wpa .ql-snow.ql-toolbar button:hover .ql-fill,.wpa .ql-snow.ql-toolbar button.ql-active .ql-fill{fill:var(--w-blue)}
.wpa .ql-snow .ql-picker-label{border-radius:8px}
.wpa .ql-snow .ql-picker.ql-expanded .ql-picker-options{border-radius:10px;border-color:var(--w-soft);box-shadow:var(--w-sh3)}
.wpa .ql-container.ql-snow{border:0;font-family:inherit;font-size:17px;height:clamp(340px,56vh,620px)}
.wpa .ql-editor{padding:22px 24px;line-height:1.75;font-size:17px;color:var(--w-ink)}
.wpa .ql-editor.ql-blank::before{font-style:normal;color:#98a2b3;left:24px}
.wpa .ql-editor blockquote{border-left:4px solid var(--w-blue);color:var(--w-ink2)}

@media (max-width:900px){
  .wpa-editor{grid-template-columns:1fr}
}
@media (max-width:782px){
  .wpa-row{grid-template-columns:1fr}
  .wpa-row:last-child>.wpa-field:not(:last-child){margin-bottom:18px}
  .wpa-input--title{font-size:21px;padding:13px 14px}
  .wpa-box__foot,.wpa-formbar{flex-direction:column-reverse;align-items:stretch}
  .wpa-box__foot{padding:14px 16px}
  .wpa .ql-toolbar.ql-snow{padding:8px 10px;flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none}
  .wpa .ql-toolbar.ql-snow::-webkit-scrollbar{display:none}
  .wpa .ql-toolbar.ql-snow .ql-formats{flex:0 0 auto}
  .wpa .ql-toolbar.ql-snow button{width:40px;height:40px}
  .wpa .ql-container.ql-snow{height:clamp(300px,50vh,480px)}
  .wpa .ql-editor{padding:18px 16px}
  .wpa .ql-editor.ql-blank::before{left:16px}
}
@media (pointer:coarse) and (min-width:783px){
  .wpa .ql-toolbar.ql-snow button{width:40px;height:40px}
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var d = document;

  // Pastikan viewport benar di iPhone (juga area aman notch)
  var vp = d.querySelector('meta[name="viewport"]');
  if (!vp) {
    vp = d.createElement('meta');
    vp.name = 'viewport';
    d.head.appendChild(vp);
  }
  vp.content = 'width=device-width, initial-scale=1, viewport-fit=cover';

  // Konfirmasi hapus: bottom sheet
  var sheet = d.createElement('div');
  sheet.className = 'wpa-sheet';
  sheet.hidden = true;
  sheet.innerHTML =
    '<div class="wpa-sheet__bg" data-close></div>' +
    '<div class="wpa-sheet__panel" role="alertdialog" aria-modal="true" aria-labelledby="wpaT" aria-describedby="wpaD">' +
      '<h2 id="wpaT"></h2><p id="wpaD"></p>' +
      '<a class="wpa-btn wpa-btn--danger wpa-btn--block" id="wpaGo" href="#">Hapus</a>' +
      '<button type="button" class="wpa-btn wpa-btn--block" id="wpaNo" data-close>Batal</button>' +
    '</div>';
  d.body.appendChild(sheet);

  var lastFocus = null;
  function openSheet(link) {
    lastFocus = link;
    d.getElementById('wpaT').textContent = 'Hapus ' + (link.getAttribute('data-type') || 'item') + '?';
    d.getElementById('wpaD').textContent = '\u201C' + (link.getAttribute('data-title') || '') + '\u201D akan dihapus permanen.';
    d.getElementById('wpaGo').setAttribute('href', link.getAttribute('href'));
    sheet.hidden = false;
    d.documentElement.style.overflow = 'hidden';
    d.getElementById('wpaNo').focus();
  }
  function closeSheet() {
    sheet.hidden = true;
    d.documentElement.style.overflow = '';
    if (lastFocus) lastFocus.focus();
  }
  d.addEventListener('click', function (e) {
    var del = e.target.closest ? e.target.closest('[data-wpa-delete]') : null;
    if (del) { e.preventDefault(); openSheet(del); return; }
    if (e.target.closest && e.target.closest('[data-close]') && !sheet.hidden) closeSheet();
  });
  d.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !sheet.hidden) closeSheet();
  });
});
</script>