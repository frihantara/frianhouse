<?php
// frihantara/gallery/index.php
require_once '../config/database.php';

// Jumlah foto yang tampil di awal & tiap kali tombol "Lihat lebih banyak" ditekan
$per_page = 16;

// Foto cadangan yang dimuat diam-diam (disembunyikan) supaya celah kosong di bawah kolom
// yang lebih pendek bisa langsung diisi tanpa menunggu tombol "Lihat lebih banyak"
$spare = 6;

// Hitung total foto
$total = (int) $pdo->query("SELECT COUNT(*) FROM gallery")->fetchColumn();

// Ambil foto mulai dari urutan ke-$offset sebanyak $limit
function gallery_fetch(PDO $pdo, int $offset, int $limit): array {
    $stmt = $pdo->query("SELECT * FROM gallery ORDER BY created_at DESC, id DESC LIMIT " . max(1, $limit) . " OFFSET " . max(0, $offset));
    return $stmt->fetchAll();
}

// Cetak HTML kartu foto (dipakai halaman pertama & permintaan "lihat lebih banyak")
// $visible = berapa foto pertama yang langsung tampil; sisanya disembunyikan dulu (cadangan)
function gallery_render(array $rows, ?int $visible = null): void {
    foreach ($rows as $i => $img) {
        $is_hidden = ($visible !== null && $i >= $visible);
        $src = ($img['source_type'] === 'link') ? $img['image_path'] : '../assets/uploads/' . $img['image_path'];
        ?>
        <a href="javascript:void(0)" class="masonry-item reveal" style="--d: <?= ($i % 12) * 0.06 ?>s;"<?= $is_hidden ? ' hidden' : '' ?>
           data-id="<?= (int)$img['id'] ?>" data-src="<?= htmlspecialchars($src) ?>" data-title="<?= htmlspecialchars($img['title']) ?>">
            <div class="img-box">
                <img src="<?= htmlspecialchars($src) ?>" class="masonry-img" alt="<?= htmlspecialchars($img['title']) ?>" decoding="async">
            </div>
        </a>
        <?php
    }
}

// Permintaan AJAX untuk tombol "Lihat lebih banyak": kirim potongan HTML saja, tanpa header/footer
if (isset($_GET['ajax'])) {
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $limit  = min(30, max(1, (int)($_GET['limit'] ?? $per_page)));
    header('Content-Type: text/html; charset=utf-8');
    gallery_render(gallery_fetch($pdo, $offset, $limit));
    exit;
}

// Halaman pertama: $per_page foto tampil + $spare foto cadangan (tersembunyi)
$galleries = gallery_fetch($pdo, 0, $per_page + $spare);

include '../includes/header.php';
?>

<style>
    /* ==========================================================================
       NEO-BRUTALIST GALLERY PAGE - SUPER INTERACTIVE
       ========================================================================== */
    :root {
        --font-heading: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        --font-body: monospace;
        --text-main: #111111;
        --text-muted: #666666;
        --accent-color: #ff3300;
        --surface-color: #ffffff;
        --border-color: #e5e5e5;
        --border-dark: #111111;
    }

    /* ANIMATIONS */
    @keyframes slideUp { to { transform: translateY(0); } }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }
    
    /* Animasi saat scroll dimatikan: elemen langsung tampil. Animasi hero di awal halaman tetap jalan. */
    .reveal, .reveal.in { opacity: 1; translate: none; }

    /* ==========================================================================
       HERO SECTION
       ========================================================================== */
    .gallery-hero {
        position: relative;
        padding: 80px 5% 50px;
        border-bottom: 2px solid var(--border-dark);
        background-color: var(--surface-color);
        overflow: hidden;
        text-align: center;
    }

    .hero-bg-pattern {
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px);
        background-size: 30px 30px;
        opacity: 0.6;
        z-index: 0;
        pointer-events: none;
    }

    .gallery-hero-content {
        position: relative;
        z-index: 2;
        max-width: 1000px;
        margin: 0 auto;
    }

    .gallery-label {
        font-family: var(--font-body);
        font-size: 13px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 2px;
        color: var(--text-main);
        margin-bottom: 30px;
        display: inline-block;
        border: 2px solid var(--border-dark);
        padding: 8px 16px;
        background: var(--surface-color);
        box-shadow: 4px 4px 0 var(--border-dark);
        opacity: 0;
        animation: fadeUp 1s forwards;
        animation-delay: 0.2s;
    }

    .gallery-title-wrapper {
        overflow: hidden;
        margin-bottom: 20px;
    }

    .gallery-title {
        font-family: var(--font-heading);
        font-size: clamp(60px, 15vw, 180px);
        font-weight: 900;
        line-height: 0.85;
        letter-spacing: -0.04em;
        color: var(--text-main);
        margin: 0;
        text-transform: uppercase;
        cursor: crosshair;
        transform: translateY(100%);
        animation: slideUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        animation-delay: 0.3s;
        transition: 0.5s;
    }

    .gallery-title:hover {
        color: transparent;
        -webkit-text-stroke: 2px var(--border-dark);
        text-shadow: 10px 10px 0px rgba(0,0,0,0.05);
    }

    .gallery-title .accent {
        color: var(--accent-color);
        -webkit-text-stroke: 0;
    }

    .gallery-subtitle {
        font-family: var(--font-body);
        font-size: clamp(16px, 2vw, 22px);
        color: var(--text-muted);
        line-height: 1.6;
        max-width: 600px;
        margin: 30px auto 0;
        opacity: 0;
        animation: fadeUp 1s forwards;
        animation-delay: 0.5s;
    }

    /* ==========================================================================
       MARQUEE SEPARATOR
       ========================================================================== */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; white-space: nowrap; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* ==========================================================================
       MASONRY GRID (Pinterest Style)
       ========================================================================== */
    .gallery-section { padding: 40px 4%; background: var(--surface-color); }
    @media (min-width: 768px) { .gallery-section { padding: 80px 5%; } }
    
    .list-meta {
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;
        padding-bottom: 20px; margin-bottom: 20px; border-bottom: 2px solid var(--border-dark);
        font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px;
    }
    .list-meta b { background: var(--border-dark); color: var(--surface-color); padding: 8px 16px; font-weight: 700; }
    
    /* Layout masonry pintar: jumlah kolom otomatis menyesuaikan lebar layar,
       foto mengisi ruang kosong yang paling atas dulu (sejajar), bukan menumpuk ke bawah.
       Tinggi tiap foto dihitung oleh JS (lihat layoutGrid). */
    .masonry-grid {
        --gap: 14px;
        --row: 8px;
        --col-min: 130px;
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(var(--col-min), 1fr));
        grid-auto-rows: var(--row);
        grid-auto-flow: row dense;
        column-gap: var(--gap);
        row-gap: 0;
        padding-bottom: 30px;
        position: relative; /* supaya offsetTop/offsetLeft anak dihitung dari grid (dipakai JS) */
    }
    @media (min-width: 768px) { .masonry-grid { --gap: 30px; --col-min: 240px; padding-bottom: 40px; } }

    /* Item Gallery */
    .masonry-item {
        align-self: start;
        padding-bottom: var(--gap);
        position: relative;
        cursor: pointer;
        display: block;
        transition: transform 0.4s ease, opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s);
    }
    
    .img-box {
        position: relative;
        overflow: hidden;
        border: 2px solid var(--border-dark);
        background: var(--bg-color);
        box-shadow: 3px 3px 0 var(--border-dark);
        transition: 0.3s ease;
    }
    .masonry-item:not(.ready) { visibility: hidden; }
    .masonry-item[hidden] { display: none !important; }
    @media (min-width: 768px) {
        .img-box { box-shadow: 6px 6px 0 var(--border-dark); }
    }

    .masonry-item:hover .img-box {
        transform: translate(-4px, -4px);
        box-shadow: 10px 10px 0 var(--accent-color);
    }

    .masonry-img {
        width: 100%;
        height: auto;
        display: block;
        filter: grayscale(100%);
        transition: 0.6s cubic-bezier(0.25, 1, 0.5, 1);
    }
    
    .masonry-item:hover .masonry-img {
        filter: grayscale(0%);
        transform: scale(1.05);
    }

    /* Tombol Lihat Lebih Banyak */
    .more-wrap { text-align: center; padding-top: 20px; }
    .more-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: 14px;
        min-width: 280px; padding: 18px 24px; cursor: pointer;
        border: 2px solid var(--border-dark); background: var(--surface-color); color: var(--text-main);
        font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px;
        transition: 0.3s ease;
    }
    .more-btn:hover { background: var(--text-main); color: var(--surface-color); box-shadow: 6px 6px 0 var(--accent-color); transform: translate(-3px, -3px); }
    .more-btn:disabled { opacity: 0.5; cursor: wait; transform: none; box-shadow: none; }
    .more-btn span { display: inline-block; transition: transform 0.3s ease; }
    .more-btn:hover span { transform: translateY(4px); }
    @media (max-width: 767px) { .more-btn { width: 100%; } }

    /* ==========================================================================
       CUSTOM LIGHTBOX POPUP (HTML Murni + JS)
       ========================================================================== */
    .lightbox {
        position: fixed; inset: 0; z-index: 10000;
        background: rgba(17, 17, 17, 0.95); backdrop-filter: blur(8px);
        display: none; flex-direction: column; justify-content: center; align-items: center;
        opacity: 0; transition: opacity 0.4s ease; padding: 20px;
    }
    .lightbox.active { display: flex; opacity: 1; }
    
    /* Tombol Close silang (X) */
    .lb-close {
        position: absolute; top: 30px; right: 30px;
        background: transparent; border: none; color: #fff;
        font-size: 40px; cursor: pointer; transition: 0.2s; z-index: 10001;
        font-family: var(--font-body); line-height: 1;
    }
    .lb-close:hover { color: var(--accent-color); transform: scale(1.1) rotate(90deg); }

    /* Area konten popup */
    .lb-content {
        max-width: 90vw; max-height: 80vh;
        display: flex; flex-direction: column; align-items: center;
        transform: scale(0.95) translateY(20px); transition: 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }
    .lightbox.active .lb-content { transform: scale(1) translateY(0); }

    .lb-img {
        max-width: 100%; max-height: calc(80vh - 100px);
        object-fit: contain;
        border: 4px solid var(--surface-color);
        box-shadow: 15px 15px 0 var(--accent-color);
        background: #000;
    }

    /* Bagian bawah (Caption) */
    .lb-footer {
        margin-top: 30px;
        width: 100%;
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;
    }
    
    .lb-title {
        color: #fff; font-family: var(--font-heading); font-size: clamp(24px, 4vw, 36px);
        font-weight: 900; text-transform: uppercase; margin: 0; letter-spacing: -1px;
    }

    @media (max-width: 768px) {
        .lb-close { top: 15px; right: 20px; font-size: 35px; }
    }
</style>

<main>
    <!-- HERO SECTION -->
    <section class="gallery-hero">
        <div class="hero-bg-pattern"></div>
        <div class="gallery-hero-content">
            <div class="gallery-label">Aesthetic & Frames</div>
            <div class="gallery-title-wrapper">
                <h1 class="gallery-title">Visuals<span class="accent">.</span></h1>
            </div>
            <p class="gallery-subtitle">Arsip Fotografi & Momen Tangkapan Layar.</p>
        </div>
    </section>

    <!-- MARQUEE RUNNING TEXT -->
    <div class="marquee-container">
        <div class="marquee-content">
            <span>Photography</span> <span class="dot">✦</span>
            <span>Moments</span> <span class="dot">✦</span>
            <span>Screenshots</span> <span class="dot">✦</span>
            <span>Frames</span> <span class="dot">✦</span>
            <span>Visuals</span> <span class="dot">✦</span>
            <span>Photography</span> <span class="dot">✦</span>
            <span>Moments</span> <span class="dot">✦</span>
            <span>Screenshots</span> <span class="dot">✦</span>
            <span>Frames</span> <span class="dot">✦</span>
            <span>Visuals</span> <span class="dot">✦</span>
        </div>
    </div>

    <!-- GALLERY GRID -->
    <section class="gallery-section">
        <div class="list-meta"><b>Arsip Visual</b></div>

        <?php if(count($galleries) > 0): ?>
            <div class="masonry-grid" id="masonry-grid">
                <?php gallery_render($galleries, $per_page); ?>
            </div>

            <?php if($total > $per_page): ?>
                <div class="more-wrap" id="more-wrap">
                    <button type="button" class="more-btn" id="more-btn" data-total="<?= $total ?>">
                        Lihat lebih banyak <span>&darr;</span>
                    </button>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <p style="text-align: center; color: var(--text-muted); font-family: var(--font-body); font-weight: 700; text-transform: uppercase; padding: 60px 0; border-top: 2px solid var(--border-dark);">Arsip visual masih kosong.</p>
        <?php endif; ?>
    </section>
</main>

<!-- LIGHTBOX HTML -->
<div class="lightbox" id="lightbox">
    <button class="lb-close" onclick="closeLightbox()">&times;</button>
    <div class="lb-content">
        <img src="" id="lb-image" class="lb-img" alt="">
        <div class="lb-footer">
            <h3 id="lb-title" class="lb-title"></h3>
        </div>
    </div>
</div>

<script>
    /* Tata letak masonry: hitung tinggi tiap foto lalu tentukan berapa baris yang dipakai */
    var gridEl = document.getElementById('masonry-grid');
    var layoutRaf = 0;
    var PER_PAGE = <?= (int)$per_page ?>;
    var SPARE    = <?= (int)$spare ?>;
    var TOTAL    = <?= (int)$total ?>;

    function layoutGrid() {
        if (!gridEl) return;
        var cs  = getComputedStyle(gridEl);
        var row = parseFloat(cs.getPropertyValue('--row')) || 8;
        var gap = parseFloat(cs.getPropertyValue('--gap')) || 14;
        gridEl.querySelectorAll('.masonry-item.ready:not([hidden])').forEach(function (item) {
            var h = item.querySelector('.img-box').offsetHeight;
            item.style.gridRowEnd = 'span ' + Math.ceil((h + gap) / row);
        });
    }
    function scheduleLayout() {
        if (layoutRaf) return;
        layoutRaf = requestAnimationFrame(function () { layoutRaf = 0; layoutGrid(); });
    }

    // Foto baru dianggap siap setelah gambarnya termuat, baru dimunculkan
    function initItems(root) {
        root.querySelectorAll('.masonry-item:not([data-init])').forEach(function (item) {
            item.setAttribute('data-init', '1');
            var img = item.querySelector('img');
            var done = function () {
                item.classList.add('ready');
                scheduleLayout();
                item.classList.add('in');
            };
            if (img.complete) done();
            else { img.addEventListener('load', done); img.addEventListener('error', done); }
        });
    }

    function whenLoaded(item) {
        return new Promise(function (resolve) {
            var img = item.querySelector('img');
            if (img.complete) return resolve();
            img.addEventListener('load', resolve);
            img.addEventListener('error', resolve);
        });
    }

    /* Hitung "bawah" tiap kolom, supaya tahu seberapa besar celah kosong di kolom yang lebih pendek */
    function columnInfo() {
        var cs     = getComputedStyle(gridEl);
        var tracks = cs.gridTemplateColumns.split(' ').filter(Boolean);
        var colW   = parseFloat(tracks[0]) || 130;
        var gap    = parseFloat(cs.columnGap) || 14;
        var bottoms = tracks.map(function () { return 0; });
        gridEl.querySelectorAll('.masonry-item.ready:not([hidden])').forEach(function (item) {
            var c = Math.min(bottoms.length - 1, Math.max(0, Math.round(item.offsetLeft / (colW + gap))));
            bottoms[c] = Math.max(bottoms[c], item.offsetTop + item.offsetHeight);
        });
        var max = Math.max.apply(null, bottoms), min = Math.min.apply(null, bottoms);
        return { spread: max - min, colW: colW };
    }
    // Selisih bawah kolom yang masih dianggap rapi (boleh tidak sama persis)
    function isBalanced() {
        var info = columnInfo();
        return info.spread <= info.colW * 0.5;
    }

    function hiddenItems() { return gridEl.querySelectorAll('.masonry-item[hidden]'); }

    /* Munculkan foto cadangan satu per satu. Minimal $min foto, lalu lanjut selama
       masih ada celah kosong di bawah kolom yang lebih pendek (maks. 8 foto ekstra). */
    async function revealNext(min, balance) {
        var shown = 0, extra = 0;
        while (true) {
            var next = hiddenItems()[0];
            if (!next) break;
            if (shown >= min) {
                if (!balance || extra >= 8 || isBalanced()) break;
                extra++;
            }
            await whenLoaded(next);
            next.hidden = false;
            next.classList.add('ready');
            layoutGrid();            // langsung hitung ulang supaya ukuran kolom akurat
            shown++;
        }
        return shown;
    }

    /* Pastikan stok foto cadangan (tersembunyi) cukup, ambil dari server kalau kurang */
    var loading = false;
    async function ensurePool(n) {
        if (loading) return;
        loading = true;
        try {
            while (hiddenItems().length < n && gridEl.children.length < TOTAL) {
                var need = Math.min(30, n - hiddenItems().length);
                var res = await fetch(window.location.pathname + '?ajax=1&offset=' + gridEl.children.length + '&limit=' + need, { credentials: 'same-origin' });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                var tmp = document.createElement('div');
                tmp.innerHTML = await res.text();
                var added = Array.prototype.slice.call(tmp.children);
                if (!added.length) { TOTAL = gridEl.children.length; break; }
                var known = {};
                gridEl.querySelectorAll('.masonry-item').forEach(function (el) { known[el.getAttribute('data-id')] = 1; });
                added.forEach(function (el) {
                    if (known[el.getAttribute('data-id')]) { TOTAL--; return; } // hindari foto dobel
                    el.hidden = true;
                    gridEl.appendChild(el);
                });
                initItems(gridEl);
            }
        } finally { loading = false; }
    }

    function updateMoreButton() {
        var wrap = document.getElementById('more-wrap');
        if (wrap && hiddenItems().length === 0 && gridEl.children.length >= TOTAL) wrap.remove();
    }

    /* Isi celah kosong di awal (setelah foto yang tampil selesai dimuat) dan saat layar berubah ukuran */
    async function balanceNow() {
        if (!gridEl) return;
        var shownItems = Array.prototype.slice.call(gridEl.querySelectorAll('.masonry-item:not([hidden])'));
        await Promise.all(shownItems.map(whenLoaded));
        layoutGrid();
        await revealNext(0, true);
        updateMoreButton();
    }

    var resizeTimer = 0;
    window.addEventListener('resize', function () {
        scheduleLayout();
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(balanceNow, 250);
    });
    window.addEventListener('load', scheduleLayout);

    if (gridEl) {
        initItems(gridEl);
        balanceNow().then(function () { return ensurePool(SPARE); }).catch(function () {});
    }

    /* Tombol "Lihat lebih banyak" */
    (function () {
        var btn = document.getElementById('more-btn');
        if (!btn || !gridEl) return;
        var label = btn.innerHTML;

        btn.addEventListener('click', async function () {
            btn.disabled = true;
            btn.textContent = 'Memuat...';
            try {
                await ensurePool(PER_PAGE + SPARE);
                await revealNext(PER_PAGE, true);
                updateMoreButton();
                await ensurePool(SPARE);
                btn.disabled = false;
                btn.innerHTML = label;
            } catch (e) {
                btn.disabled = false;
                btn.textContent = 'Gagal memuat, coba lagi';
            }
        });
    })();

    /* Logika Lightbox Kustom */
    const lightbox = document.getElementById('lightbox');
    const lbImg = document.getElementById('lb-image');
    const lbTitle = document.getElementById('lb-title');

    function openLightbox(src, title) {
        lbImg.src = src;
        lbTitle.textContent = title;

        lightbox.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeLightbox() {
        lightbox.classList.remove('active');
        document.body.style.overflow = 'auto';
    }

    // Klik foto (termasuk foto yang dimuat belakangan)
    document.getElementById('masonry-grid') && document.getElementById('masonry-grid').addEventListener('click', function (e) {
        var item = e.target.closest('.masonry-item');
        if (item) openLightbox(item.getAttribute('data-src'), item.getAttribute('data-title'));
    });

    lightbox.addEventListener('click', function(e) {
        if (e.target === lightbox) closeLightbox();
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && lightbox.classList.contains('active')) {
            closeLightbox();
        }
    });
</script>

<?php include '../includes/footer.php'; ?>