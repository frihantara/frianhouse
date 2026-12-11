<?php
// frihantara/includes/preloader.php
// Layar loading. Dipanggil dari index.php lewat: include 'includes/preloader.php';
// Muncul sekali per sesi browser (pindah antar halaman tidak diulang), jadi tidak mengganggu pembaca.
// CATATAN: jangan menulis tag penutup PHP di dalam komentar, karena akan memutus mode PHP.

$pl_name = 'FrihanHouse';  // teks wordmark
$pl_mono = 'F';            // huruf monogram kalau belum ada logo gambar
$pl_logo = '/logo.png';     // logo di root folder (kosongkan kalau mau pakai monogram huruf)
?>
<noscript><style>#pl{display:none!important}</style></noscript>
<style>
    #pl {
        --pl-ink: #111111; --pl-paper: #ffffff; --pl-accent: #ff3300;
        position: fixed; inset: 0; z-index: 99999;
        display: flex; align-items: center; justify-content: center;
        font-family: monospace; color: var(--pl-paper);
        /* jaring pengaman tanpa JS: otomatis hilang setelah 8 detik */
        animation: plFailsafe .01s linear 8s forwards;
    }
    @keyframes plFailsafe { to { opacity: 0; visibility: hidden; } }
    html.pl-active, html.pl-active body { overflow: hidden; }

    /* Dua tirai hitam yang membuka seperti panggung saat selesai */
    #pl .pl-panel {
        position: absolute; left: 0; width: 100%; height: 50.5%;
        background: var(--pl-ink);
        transition: transform .95s cubic-bezier(.76, 0, .24, 1);
    }
    #pl .pl-top { top: 0; }
    #pl .pl-bot { bottom: 0; }
    /* pola titik, senada dengan hero halaman artikel */
    #pl .pl-panel::after {
        content: ""; position: absolute; inset: 0;
        background-image: radial-gradient(rgba(255,255,255,.09) 1.5px, transparent 1.5px);
        background-size: 30px 30px;
    }

    #pl .pl-center {
        position: relative; z-index: 2;
        display: flex; flex-direction: column; align-items: center; gap: 34px;
        padding: 0 5%;
        transition: opacity .4s ease, transform .5s cubic-bezier(.16,1,.3,1);
    }

    /* Logo: kotak putih bergaya brutalist, bayangan merah "menyembul" */
    #pl .pl-logo {
        width: 92px; height: 92px;
        display: flex; align-items: center; justify-content: center;
        background: var(--pl-paper); color: var(--pl-ink);
        border: 3px solid var(--pl-paper);
        font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        font-weight: 900; font-size: 60px; line-height: 1; letter-spacing: -.04em;
        box-shadow: 0 0 0 var(--pl-accent);
        animation:
            plLogoIn .9s cubic-bezier(.16,1,.3,1) both,
            plShadow 1.2s cubic-bezier(.16,1,.3,1) .5s forwards;
    }
    #pl .pl-logo img { width: 70%; height: 70%; object-fit: contain; display: block; }
    @keyframes plLogoIn {
        from { transform: translateY(30px) rotate(-8deg) scale(.6); opacity: 0; }
        to   { transform: none; opacity: 1; }
    }
    @keyframes plShadow { to { box-shadow: 9px 9px 0 var(--pl-accent); transform: translate(-4px, -4px); } }

    /* Wordmark: tiap huruf naik dari garis */
    #pl .pl-word {
        display: flex; gap: .02em;
        font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        font-weight: 900; text-transform: uppercase;
        font-size: clamp(28px, 7vw, 56px); line-height: 1; letter-spacing: -.02em;
    }
    #pl .pl-word .pl-dot { color: var(--pl-accent); }
    #pl .pl-word span { display: inline-block; overflow: hidden; padding-bottom: .08em; }
    #pl .pl-word b {
        display: block; font-weight: inherit;
        transform: translateY(115%);
        animation: plRise .8s cubic-bezier(.16,1,.3,1) calc(.35s + var(--i) * .055s) forwards;
    }
    @keyframes plRise { to { transform: translateY(0); } }

    /* Hitungan 000 → 100 + garis progres */
    #pl .pl-meta {
        width: min(280px, 72vw);
        display: flex; align-items: center; gap: 14px;
        font-size: 12px; font-weight: 700; letter-spacing: 2px;
        animation: plFade .6s ease 1s both;
    }
    @keyframes plFade { from { opacity: 0; } to { opacity: 1; } }
    #pl .pl-count { color: var(--pl-accent); min-width: 3ch; font-variant-numeric: tabular-nums; }
    #pl .pl-bar { flex: 1; height: 4px; background: rgba(255,255,255,.18); overflow: hidden; }
    #pl .pl-bar i { display: block; height: 100%; background: var(--pl-accent); transform: scaleX(0); transform-origin: left; }
    #pl .pl-label { text-transform: uppercase; opacity: .6; }

    /* Keluar: isi memudar, tirai membuka ke atas dan bawah */
    #pl.pl-out { pointer-events: none; }
    #pl.pl-out .pl-center { opacity: 0; transform: translateY(-18px); }
    #pl.pl-out .pl-top { transform: translateY(-101%); transition-delay: .3s; }
    #pl.pl-out .pl-bot { transform: translateY(101%);  transition-delay: .3s; }

    @media (prefers-reduced-motion: reduce) {
        #pl .pl-logo, #pl .pl-word b, #pl .pl-meta { animation: plFade .5s ease both; transform: none; }
        #pl .pl-logo { box-shadow: 9px 9px 0 var(--pl-accent); }
        #pl.pl-out .pl-top, #pl.pl-out .pl-bot { transform: none; opacity: 0; transition: opacity .4s ease; }
    }
</style>

<div id="pl" role="status" aria-live="polite" aria-label="Memuat halaman">
    <div class="pl-panel pl-top"></div>
    <div class="pl-panel pl-bot"></div>
    <div class="pl-center">
        <div class="pl-logo" aria-hidden="true">
            <?php if ($pl_logo !== ''): ?>
                <img src="<?= htmlspecialchars($pl_logo) ?>" alt="">
            <?php else: ?>
                <?= htmlspecialchars($pl_mono) ?>
            <?php endif; ?>
        </div>
        <div class="pl-word" aria-hidden="true">
            <?php foreach (mb_str_split($pl_name) as $i => $ch): ?><span><b style="--i:<?= $i ?>"><?= htmlspecialchars($ch) ?></b></span><?php endforeach; ?><span><b class="pl-dot" style="--i:<?= mb_strlen($pl_name) ?>">.</b></span>
        </div>
        <div class="pl-meta" aria-hidden="true">
            <span class="pl-count">000</span>
            <span class="pl-bar"><i></i></span>
            <span class="pl-label">Memuat</span>
        </div>
    </div>
</div>

<script>
(function () {
    var pl = document.getElementById('pl');
    if (!pl) return;
    var root = document.documentElement;

    // Sudah pernah tampil di sesi ini? Langsung lewati.
    try { if (sessionStorage.getItem('frihantara_preloader') === '1') { pl.remove(); return; } } catch (e) {}

    root.classList.add('pl-active');
    var cnt = pl.querySelector('.pl-count'), bar = pl.querySelector('.pl-bar i');
    var MIN = 1600;                       // tampil minimal 1,6 detik biar animasinya sempat terbaca
    var start = performance.now(), loaded = false, finished = false, p = 0;

    function set(v) {
        p = v;
        cnt.textContent = ('00' + Math.round(v)).slice(-3);
        bar.style.transform = 'scaleX(' + (v / 100) + ')';
    }

    function finish() {
        if (finished) return;
        finished = true;
        set(100);
        pl.classList.add('pl-out');
        try { sessionStorage.setItem('frihantara_preloader', '1'); } catch (e) {}
        setTimeout(function () {
            root.classList.remove('pl-active');
            if (pl.parentNode) pl.parentNode.removeChild(pl);
        }, 1400);
    }

    function tick(now) {
        if (finished) return;
        var elapsed = now - start;
        var target = loaded ? 100 : Math.min(88, (elapsed / MIN) * 88);
        set(p + (target - p) * 0.12);
        if (loaded && elapsed >= MIN && p > 99.4) { finish(); return; }
        requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);

    if (document.readyState === 'complete') loaded = true;
    else window.addEventListener('load', function () { loaded = true; });
    setTimeout(function () { loaded = true; }, 6000);   // jaring pengaman kalau ada aset yang macet
})();
</script>
