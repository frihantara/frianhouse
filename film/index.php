<?php
// frihantara/film/index.php
require_once '../config/database.php';

// Semua data film/series/aktor diambil dari database (diedit lewat admin), tanpa API luar.
$all = ['film' => [], 'series' => [], 'actor' => []];
$data = [];
foreach ($pdo->query("SELECT * FROM film_favorites ORDER BY rank_no ASC, id ASC")->fetchAll() as $r) {
    if (!isset($all[$r['type']])) continue;
    $all[$r['type']][] = $r;
    $data[] = [
        'id' => (int)$r['id'], 'type' => $r['type'], 'title' => $r['title'],
        'image_url' => $r['image_url'], 'note' => $r['note'], 'rank_no' => (int)$r['rank_no'],
        'rating' => $r['rating'] ?? null, 'description' => $r['description'] ?? '',
        'cast_list' => $r['cast_list'] ?? '', 'country' => $r['country'] ?? '', 'imdb_url' => $r['imdb_url'] ?? '',
    ];
}
$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$has_any = $data !== [];

// Section hanya tampil kalau ada isinya
function film_section(string $label, string $type, array $rows): void {
    if (!$rows) return;
    $actor = ($type === 'actor');
    ?>
    <section class="film-section">
        <div class="list-meta"><b><?= htmlspecialchars($label) ?></b><span><?= count($rows) ?> pilihan</span></div>
        <div class="film-grid">
            <?php foreach ($rows as $i => $r): $rank = (int)$r['rank_no']; ?>
                <article class="film-card reveal<?= (!$actor && $rank <= 3) ? ' top' : '' ?>" style="--d: <?= ($i % 8) * 0.06 ?>s;" data-open="<?= (int)$r['id'] ?>" tabindex="0" role="button" aria-label="Lihat detail <?= htmlspecialchars($r['title']) ?>">
                    <div class="film-poster">
                        <?php if (!$actor): ?><span class="film-rank">#<?= $rank ?></span><?php endif; ?>
                        <?php if ($r['image_url']): ?>
                            <img src="<?= htmlspecialchars($r['image_url']) ?>" alt="<?= htmlspecialchars($r['title']) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">
                        <?php endif; ?>
                        <span class="film-initial"><?= htmlspecialchars(mb_strtoupper(mb_substr($r['title'], 0, 1))) ?></span>
                    </div>
                    <h3 class="film-name"><?= htmlspecialchars($r['title']) ?></h3>
                    <?php
                    $sub = [];
                    if ($actor) { if (!empty($r['country'])) $sub[] = htmlspecialchars($r['country']); }
                    else if (isset($r['rating']) && $r['rating'] !== null) $sub[] = '<span class="film-star">&#9733; ' . htmlspecialchars(str_replace('.', ',', $r['rating'])) . '</span>';
                    if ($r['note'] !== '') $sub[] = htmlspecialchars($r['note']);
                    if ($sub): ?><p class="film-note"><?= implode(' &middot; ', $sub) ?></p><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
}

include '../includes/header.php';
?>

<style>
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
    @keyframes slideUp { to { transform: translateY(0); } }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }

    /* Animasi saat scroll dimatikan: elemen langsung tampil. Animasi hero di awal halaman tetap jalan. */
    .reveal, .reveal.in { opacity: 1; translate: none; transition: transform .3s ease, box-shadow .3s ease; }

    /* HERO */
    .film-hero { position: relative; padding: 80px 5% 50px; border-bottom: 2px solid var(--border-dark); background: var(--surface-color); overflow: hidden; text-align: center; }
    .hero-bg-pattern { position: absolute; inset: 0; background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px); background-size: 30px 30px; opacity: .6; pointer-events: none; }
    .film-hero-content { position: relative; z-index: 2; max-width: 1000px; margin: 0 auto; }
    .film-label { font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: var(--text-main); margin-bottom: 30px; display: inline-block; border: 2px solid var(--border-dark); padding: 8px 16px; background: var(--surface-color); box-shadow: 4px 4px 0 var(--border-dark); opacity: 0; animation: fadeUp 1s forwards .2s; }
    .film-title-wrapper { overflow: hidden; margin-bottom: 20px; }
    .film-title { font-family: var(--font-heading); font-size: clamp(60px, 15vw, 180px); font-weight: 900; line-height: .85; letter-spacing: -.04em; color: var(--text-main); margin: 0; text-transform: uppercase; cursor: crosshair; transform: translateY(100%); animation: slideUp 1s cubic-bezier(.16,1,.3,1) forwards .3s; transition: .5s; }
    .film-title:hover { color: transparent; -webkit-text-stroke: 2px var(--border-dark); text-shadow: 10px 10px 0 rgba(0,0,0,.05); }
    .film-title .accent { color: var(--accent-color); -webkit-text-stroke: 0; }
    .film-subtitle { font-family: var(--font-body); font-size: clamp(16px, 2vw, 22px); color: var(--text-muted); line-height: 1.6; max-width: 600px; margin: 30px auto 0; opacity: 0; animation: fadeUp 1s forwards .5s; }

    /* MARQUEE */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; white-space: nowrap; width: max-content; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* SECTION */
    .film-section { padding: 40px 4%; background: var(--surface-color); }
    .film-section + .film-section { border-top: 2px solid var(--border-dark); }
    @media (min-width: 768px) { .film-section { padding: 70px 5%; } }
    .list-meta { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; padding-bottom: 20px; margin-bottom: 30px; border-bottom: 2px solid var(--border-dark); font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }
    .list-meta b { background: var(--border-dark); color: var(--surface-color); padding: 8px 16px; font-weight: 700; }

    .film-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 18px; }
    @media (min-width: 600px) { .film-grid { grid-template-columns: repeat(3, 1fr); gap: 24px; } }
    @media (min-width: 900px) { .film-grid { grid-template-columns: repeat(5, 1fr); gap: 30px; } }

    .film-card { position: relative; cursor: pointer; -webkit-tap-highlight-color: transparent; }
    .film-card:focus-visible { outline: 3px solid var(--accent-color); outline-offset: 4px; }
    .film-poster { position: relative; aspect-ratio: 2 / 3; border: 2px solid var(--border-dark); background: var(--border-color); box-shadow: 6px 6px 0 var(--border-dark); overflow: hidden; transition: transform .3s ease, box-shadow .3s ease; }
    .film-poster img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; z-index: 1; }
    .film-initial { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-family: var(--font-heading); font-weight: 900; font-size: 64px; color: var(--text-muted); }
    .film-card:hover .film-poster { transform: translate(-4px, -4px); box-shadow: 10px 10px 0 var(--accent-color); }
    .film-card.top .film-poster { box-shadow: 6px 6px 0 var(--accent-color); }
    .film-rank { position: absolute; top: 0; left: 0; z-index: 2; background: var(--border-dark); color: var(--surface-color); font-family: var(--font-body); font-weight: 700; font-size: 14px; padding: 6px 12px; }
    .film-card.top .film-rank { background: var(--accent-color); }
    .film-name { font-family: var(--font-heading); font-size: 17px; font-weight: 900; text-transform: uppercase; letter-spacing: -.5px; line-height: 1.15; margin: 18px 0 4px; color: var(--text-main); }
    .film-note { font-family: var(--font-body); font-size: 12px; color: var(--text-muted); margin: 0; }
    .film-star { color: var(--accent-color); font-weight: 700; }
    .film-empty { text-align: center; color: var(--text-muted); font-family: var(--font-body); font-weight: 700; text-transform: uppercase; padding: 80px 5%; }

    /* POPUP */
    .fm-overlay { position: fixed; inset: 0; z-index: 3000; background: rgba(0,0,0,.65); display: flex; align-items: center; justify-content: center; padding: 16px; }
    .fm-overlay[hidden] { display: none !important; }
    .fm-box { position: relative; width: min(760px, 100%); max-height: 90vh; overflow-y: auto; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; background: var(--surface-color); border: 2px solid var(--border-dark); box-shadow: 8px 8px 0 var(--accent-color); padding: 24px; animation: fadeUp .3s ease; }
    .fm-close { position: sticky; top: 0; float: right; margin: -8px -8px 8px 8px; width: 40px; height: 40px; border: 2px solid var(--border-dark); background: var(--surface-color); font-size: 24px; line-height: 1; cursor: pointer; z-index: 5; color: var(--text-main); }
    .fm-close:hover { background: var(--accent-color); color: #fff; }
    .fm-back { font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; border: 2px solid var(--border-dark); background: var(--surface-color); padding: 8px 12px; cursor: pointer; margin-bottom: 16px; color: var(--text-main); }
    .fm-back:hover { background: var(--border-dark); color: #fff; }
    .fm-grid { display: grid; gap: 20px; grid-template-columns: 1fr; clear: both; }
    @media (min-width: 600px) { .fm-grid { grid-template-columns: 200px 1fr; } }
    .fm-poster { position: relative; width: 140px; aspect-ratio: 2 / 3; border: 2px solid var(--border-dark); background: var(--border-color); overflow: hidden; box-shadow: 5px 5px 0 var(--border-dark); }
    @media (min-width: 600px) { .fm-poster { width: 100%; } }
    .fm-poster img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; z-index: 1; }
    .fm-poster span { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-family: var(--font-heading); font-weight: 900; font-size: 56px; color: var(--text-muted); }
    .fm-h { font-family: var(--font-heading); font-size: clamp(24px, 5vw, 38px); font-weight: 900; text-transform: uppercase; letter-spacing: -.03em; line-height: 1.05; margin: 0 0 10px; color: var(--text-main); }
    .fm-meta { font-family: var(--font-body); font-size: 13px; color: var(--text-muted); margin: 0 0 12px; }
    .fm-tag { display: inline-block; background: var(--accent-color); color: #fff; font-family: var(--font-body); font-weight: 700; font-size: 12px; padding: 4px 10px; margin-right: 8px; }
    .stars { --p: 0%; font-size: 22px; letter-spacing: 2px; background: linear-gradient(90deg, var(--accent-color) var(--p), #d4d4d4 var(--p)); -webkit-background-clip: text; background-clip: text; color: transparent; -webkit-text-fill-color: transparent; }
    .fm-rating { font-family: var(--font-body); margin: 0 0 14px; }
    .fm-desc { font-family: var(--font-body); font-size: 14px; line-height: 1.7; color: var(--text-main); white-space: pre-line; margin: 0 0 16px; }
    .fm-sub { font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; margin: 18px 0 10px; padding-bottom: 6px; border-bottom: 2px solid var(--border-dark); }
    .fm-chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .fm-chip { font-family: var(--font-body); font-size: 13px; border: 2px solid var(--border-dark); background: var(--surface-color); color: var(--text-main); padding: 6px 12px; }
    button.fm-chip { cursor: pointer; font-weight: 700; }
    button.fm-chip:hover { background: var(--accent-color); border-color: var(--accent-color); color: #fff; }
    @media (max-width: 599px) {
        .fm-overlay { align-items: flex-end; padding: 0; }
        .fm-box { width: 100%; max-height: 92vh; padding: 18px 18px calc(24px + env(safe-area-inset-bottom, 0px)); box-shadow: none; border-left: 0; border-right: 0; border-bottom: 0; }
    }
</style>

<main>
    <section class="film-hero">
        <div class="hero-bg-pattern"></div>
        <div class="film-hero-content">
            <div class="film-label">Film, Series & Aktor</div>
            <div class="film-title-wrapper">
                <h1 class="film-title">Cinema<span class="accent">.</span></h1>
            </div>
            <p class="film-subtitle">Daftar tontonan dan wajah-wajah favorit. Klik untuk lihat detailnya.</p>
        </div>
    </section>

    <div class="marquee-container">
        <div class="marquee-content">
            <?php for ($k = 0; $k < 8; $k++): ?>
                <span>Film</span> <span class="dot">✦</span>
                <span>Series</span> <span class="dot">✦</span>
                <span>Aktor</span> <span class="dot">✦</span>
                <span>Favorit</span> <span class="dot">✦</span>
                <span>Cinema</span> <span class="dot">✦</span>
            <?php endfor; ?>
        </div>
    </div>
<script>
(function(){
  var t=document.querySelector('.marquee-content'); if(!t) return;
  var half=t.innerHTML, box=t.parentElement;
  t.innerHTML=half+half;
  while(t.scrollWidth/2 < box.clientWidth*1.2 && t.children.length<400){ t.innerHTML+=t.innerHTML; }
  // Kecepatan tetap (px/detik), sama seperti halaman football
  function setSpeed(){
    var pxPerSec = Math.max(box.clientWidth/40, 20);
    t.style.animationDuration = ((t.scrollWidth/2)/pxPerSec) + 's';
  }
  setSpeed(); window.addEventListener('resize', setSpeed);
})();
</script>

    <?php
    film_section('Film Favorit', 'film', $all['film']);
    film_section('Series Favorit', 'series', $all['series']);
    film_section('Aktor Favorit', 'actor', $all['actor']);
    if (!$has_any) echo '<p class="film-empty">Belum ada daftar.</p>';
    ?>
</main>

<div class="fm-overlay" id="fmOverlay" hidden>
    <div class="fm-box" role="dialog" aria-modal="true" aria-labelledby="fmTitle">
        <button type="button" class="fm-close" id="fmClose" aria-label="Tutup">&times;</button>
        <div id="fmBody"></div>
    </div>
</div>

<script type="application/json" id="filmData"><?= $json ?></script>
<script>
    (function () {
        // Popup detail
        var D = []; try { D = JSON.parse(document.getElementById('filmData').textContent); } catch (e) {}
        var byId = {}, actorByName = {};
        function norm(s) { return String(s || '').toLowerCase().replace(/\s+/g, ' ').trim(); }
        function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
        function castOf(r) { return String(r.cast_list || '').split(/[,\n]/).map(function (s) { return s.trim(); }).filter(Boolean); }
        D.forEach(function (r) { byId[r.id] = r; if (r.type === 'actor') actorByName[norm(r.title)] = r; });

        var ov = document.getElementById('fmOverlay'), body = document.getElementById('fmBody'), stack = [], seq = 0;

        function chip(r) { return '<button type="button" class="fm-chip" data-open="' + r.id + '">' + esc(r.title) + '</button>'; }
        function castChip(n) {
            var a = actorByName[norm(n)];
            return a ? chip(a) : '<span class="fm-chip">' + esc(n) + '</span>';
        }

        function render(r, d) {
            var keep = d ? ov.querySelector('.fm-box').scrollTop : 0;
            var actor = r.type === 'actor';
            var photo = r.image_url || (d && d.photo) || '';
            var h = '';
            if (stack.length > 1) h += '<button type="button" class="fm-back" id="fmBack">&larr; Kembali</button>';
            h += '<div class="fm-grid"><div class="fm-poster">' + (photo ? '<img src="' + esc(photo) + '" alt="" referrerpolicy="no-referrer" onerror="this.remove()">' : '') + '<span>' + esc(String(r.title).charAt(0).toUpperCase()) + '</span></div><div>';
            h += '<h2 class="fm-h" id="fmTitle">' + esc(r.title) + '</h2>';
            if (actor) {
                var country = r.country || (d && d.place) || '';
                var meta = [country, r.note].filter(Boolean).map(esc).join(' &middot; ');
                if (meta) h += '<p class="fm-meta">' + meta + '</p>';
                var bio = r.description || (d && d.bio) || '';
                if (bio) h += '<p class="fm-desc">' + esc(bio) + '</p>';
                var an = norm(r.title);
                var films = D.filter(function (x) { return x.type !== 'actor' && castOf(x).some(function (n) { return norm(n) === an; }); });
                var seen = {}; films.forEach(function (x) { seen[norm(x.title)] = 1; });
                var more = ((d && d.credits) || []).filter(function (c) { return !seen[norm(c.title)]; });
                if (films.length || more.length) {
                    h += '<div class="fm-sub">Pernah main di</div><div class="fm-chips">' + films.map(chip).join('') +
                        more.map(function (c) { return '<span class="fm-chip">' + esc(c.title) + (c.year ? ' (' + esc(c.year) + ')' : '') + '</span>'; }).join('') + '</div>';
                }
            } else {
                h += '<p class="fm-meta"><span class="fm-tag">' + (r.type === 'series' ? 'SERIES' : 'FILM') + ' #' + r.rank_no + '</span>' + esc(r.note) + '</p>';
                var rt = d ? d.rating : null;
                if (rt !== null && rt !== undefined && rt !== '' && !isNaN(parseFloat(rt))) {
                    var v = Math.max(0, Math.min(10, parseFloat(rt)));
                    h += '<p class="fm-rating"><span class="stars" style="--p:' + (v * 10) + '%">&#9733;&#9733;&#9733;&#9733;&#9733;</span> <b>' + String(rt).replace('.', ',') + '</b>/10</p>';
                }
                // Deskripsi dari admin
                var fdesc = r.description || '';
                if (fdesc) h += '<p class="fm-desc">' + esc(fdesc) + '</p>';
                var cast = castOf(r);
                if (cast.length) h += '<div class="fm-sub">Pemeran</div><div class="fm-chips">' + cast.map(castChip).join('') + '</div>';
            }
            h += '</div></div>';
            body.innerHTML = h;
            ov.querySelector('.fm-box').scrollTop = keep;
        }

        function open(r) {
            if (!r) return;
            stack.push(r); render(r, { rating: r.rating });
            ov.hidden = false; document.body.style.overflow = 'hidden';
            document.getElementById('fmClose').focus();
        }
        function close() { ov.hidden = true; document.body.style.overflow = ''; stack = []; seq++; body.innerHTML = ''; }

        document.addEventListener('click', function (e) {
            var t = e.target.closest('[data-open]');
            if (t) { e.preventDefault(); open(byId[parseInt(t.getAttribute('data-open'), 10)]); return; }
            if (e.target.closest('#fmBack')) { stack.pop(); open(stack.pop()); return; }
            if (e.target === ov || e.target.closest('#fmClose')) close();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !ov.hidden) close();
            if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('.film-card[data-open]')) { e.preventDefault(); open(byId[parseInt(e.target.getAttribute('data-open'), 10)]); }
        });
    })();
</script>

<?php include '../includes/footer.php'; ?>