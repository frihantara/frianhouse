<?php
// frihantara/music/index.php
require_once '../config/database.php';

$all = ['song' => [], 'artist' => [], 'album' => []];
$data = [];
foreach ($pdo->query("SELECT * FROM music_favorites ORDER BY rank_no ASC, id ASC")->fetchAll() as $r) {
    if (!isset($all[$r['type']])) continue;
    $all[$r['type']][] = $r;
    $data[] = [
        'id' => (int)$r['id'], 'type' => $r['type'], 'title' => $r['title'], 'artist' => $r['artist'], 'album' => $r['album'],
        'year' => $r['year'], 'genre' => $r['genre'], 'country' => $r['country'], 'image_url' => $r['image_url'],
        'apple_url' => $r['apple_url'], 'preview_url' => $r['preview_url'], 'note' => $r['note'],
        'description' => $r['description'] ?? '', 'rank_no' => (int)$r['rank_no'],
    ];
}
$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$has_any = $data !== [];

function music_section(string $label, string $type, array $rows): void {
    if (!$rows) return;
    ?>
    <section class="mu-section">
        <div class="list-meta"><b><?= htmlspecialchars($label) ?></b><span><?= count($rows) ?> pilihan</span></div>
        <div class="mu-grid">
            <?php foreach ($rows as $i => $r): $rank = (int)$r['rank_no']; ?>
                <article class="mu-card reveal<?= $rank <= 3 ? ' top' : '' ?>" style="--d: <?= ($i % 8) * 0.06 ?>s;" data-open="<?= (int)$r['id'] ?>" tabindex="0" role="button" aria-label="Lihat detail <?= htmlspecialchars($r['title']) ?>">
                    <div class="mu-cover">
                        <span class="mu-rank">#<?= $rank ?></span>
                        <?php if ($r['image_url']): ?>
                            <img src="<?= htmlspecialchars($r['image_url']) ?>" alt="<?= htmlspecialchars($r['title']) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">
                        <?php endif; ?>
                        <span class="mu-initial"><?= htmlspecialchars(mb_strtoupper(mb_substr($r['title'], 0, 1))) ?></span>
                    </div>
                    <h3 class="mu-name"><?= htmlspecialchars($r['title']) ?></h3>
                    <?php
                    $sub = $type === 'artist' ? [$r['genre']] : [$r['artist'], $r['year']];
                    $sub = array_filter($sub, function ($x) { return $x !== ''; });
                    if ($sub): ?><p class="mu-note"><?= htmlspecialchars(implode(' · ', $sub)) ?></p><?php endif; ?>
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
    .mu-hero { position: relative; padding: 80px 5% 50px; border-bottom: 2px solid var(--border-dark); background: var(--surface-color); overflow: hidden; text-align: center; }
    .hero-bg-pattern { position: absolute; inset: 0; background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px); background-size: 30px 30px; opacity: .6; pointer-events: none; }
    .mu-hero-content { position: relative; z-index: 2; max-width: 1000px; margin: 0 auto; }
    .mu-label { font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: var(--text-main); margin-bottom: 30px; display: inline-block; border: 2px solid var(--border-dark); padding: 8px 16px; background: var(--surface-color); box-shadow: 4px 4px 0 var(--border-dark); opacity: 0; animation: fadeUp 1s forwards .2s; }
    .mu-title-wrapper { overflow: hidden; margin-bottom: 20px; }
    .mu-title { font-family: var(--font-heading); font-size: clamp(60px, 15vw, 180px); font-weight: 900; line-height: .85; letter-spacing: -.04em; color: var(--text-main); margin: 0; text-transform: uppercase; cursor: crosshair; transform: translateY(100%); animation: slideUp 1s cubic-bezier(.16,1,.3,1) forwards .3s; transition: .5s; }
    .mu-title:hover { color: transparent; -webkit-text-stroke: 2px var(--border-dark); text-shadow: 10px 10px 0 rgba(0,0,0,.05); }
    .mu-title .accent { color: var(--accent-color); -webkit-text-stroke: 0; }
    .mu-subtitle { font-family: var(--font-body); font-size: clamp(16px, 2vw, 22px); color: var(--text-muted); line-height: 1.6; max-width: 600px; margin: 30px auto 0; opacity: 0; animation: fadeUp 1s forwards .5s; }

    /* MARQUEE */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; white-space: nowrap; width: max-content; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* SECTION */
    .mu-section { padding: 40px 4%; background: var(--surface-color); }
    .mu-section + .mu-section { border-top: 2px solid var(--border-dark); }
    @media (min-width: 768px) { .mu-section { padding: 70px 5%; } }
    .list-meta { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; padding-bottom: 20px; margin-bottom: 30px; border-bottom: 2px solid var(--border-dark); font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }
    .list-meta b { background: var(--border-dark); color: var(--surface-color); padding: 8px 16px; font-weight: 700; }

    .mu-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 18px; }
    @media (min-width: 600px) { .mu-grid { grid-template-columns: repeat(3, 1fr); gap: 24px; } }
    @media (min-width: 900px) { .mu-grid { grid-template-columns: repeat(5, 1fr); gap: 30px; } }

    .mu-card { position: relative; cursor: pointer; -webkit-tap-highlight-color: transparent; }
    .mu-card:focus-visible { outline: 3px solid var(--accent-color); outline-offset: 4px; }
    .mu-cover { position: relative; aspect-ratio: 1 / 1; border: 2px solid var(--border-dark); background: var(--border-color); box-shadow: 6px 6px 0 var(--border-dark); overflow: hidden; transition: transform .3s ease, box-shadow .3s ease; }
    .mu-cover img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; z-index: 1; }
    .mu-initial { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-family: var(--font-heading); font-weight: 900; font-size: 64px; color: var(--text-muted); }
    .mu-card:hover .mu-cover { transform: translate(-4px, -4px); box-shadow: 10px 10px 0 var(--accent-color); }
    .mu-card.top .mu-cover { box-shadow: 6px 6px 0 var(--accent-color); }
    .mu-rank { position: absolute; top: 0; left: 0; z-index: 2; background: var(--border-dark); color: var(--surface-color); font-family: var(--font-body); font-weight: 700; font-size: 14px; padding: 6px 12px; }
    .mu-card.top .mu-rank { background: var(--accent-color); }
    .mu-name { font-family: var(--font-heading); font-size: 17px; font-weight: 900; text-transform: uppercase; letter-spacing: -.5px; line-height: 1.15; margin: 18px 0 4px; color: var(--text-main); }
    .mu-note { font-family: var(--font-body); font-size: 12px; color: var(--text-muted); margin: 0; }
    .mu-empty { text-align: center; color: var(--text-muted); font-family: var(--font-body); font-weight: 700; text-transform: uppercase; padding: 80px 5%; }

    /* POPUP */
    .mp-overlay { position: fixed; inset: 0; z-index: 3000; background: rgba(0,0,0,.65); display: flex; align-items: center; justify-content: center; padding: 16px; }
    .mp-overlay[hidden] { display: none !important; }
    .mp-box { position: relative; width: min(760px, 100%); max-height: 90vh; overflow-y: auto; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; background: var(--surface-color); border: 2px solid var(--border-dark); box-shadow: 8px 8px 0 var(--accent-color); padding: 24px; animation: fadeUp .3s ease; }
    .mp-close { position: sticky; top: 0; float: right; margin: -8px -8px 8px 8px; width: 40px; height: 40px; border: 2px solid var(--border-dark); background: var(--surface-color); font-size: 24px; line-height: 1; cursor: pointer; z-index: 5; color: var(--text-main); }
    .mp-close:hover { background: var(--accent-color); color: #fff; }
    .mp-back { font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; border: 2px solid var(--border-dark); background: var(--surface-color); padding: 8px 12px; cursor: pointer; margin-bottom: 16px; color: var(--text-main); }
    .mp-back:hover { background: var(--border-dark); color: #fff; }
    .mp-grid { display: grid; gap: 20px; grid-template-columns: 1fr; clear: both; }
    @media (min-width: 600px) { .mp-grid { grid-template-columns: 220px 1fr; } }
    .mp-cover { position: relative; width: 160px; aspect-ratio: 1 / 1; border: 2px solid var(--border-dark); background: var(--border-color); overflow: hidden; box-shadow: 5px 5px 0 var(--border-dark); }
    @media (min-width: 600px) { .mp-cover { width: 100%; } }
    .mp-cover img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; z-index: 1; }
    .mp-cover span { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-family: var(--font-heading); font-weight: 900; font-size: 56px; color: var(--text-muted); }
    .mp-h { font-family: var(--font-heading); font-size: clamp(24px, 5vw, 38px); font-weight: 900; text-transform: uppercase; letter-spacing: -.03em; line-height: 1.05; margin: 0 0 10px; color: var(--text-main); }
    .mp-meta { font-family: var(--font-body); font-size: 13px; color: var(--text-muted); margin: 0 0 12px; }
    .mp-tag { display: inline-block; background: var(--accent-color); color: #fff; font-family: var(--font-body); font-weight: 700; font-size: 12px; padding: 4px 10px; margin-right: 8px; }
    .mp-desc { font-family: var(--font-body); font-size: 14px; line-height: 1.7; color: var(--text-main); white-space: pre-line; margin: 0 0 16px; }
    .mp-note { font-family: var(--font-body); font-size: 13px; line-height: 1.6; border: 2px solid var(--border-dark); border-left-width: 8px; border-left-color: var(--accent-color); padding: 10px 14px; margin: 0 0 16px; }
    .mp-note b { display: block; font-size: 11px; text-transform: uppercase; letter-spacing: 2px; margin-bottom: 4px; }
    .mp-sub { font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; margin: 18px 0 10px; padding-bottom: 6px; border-bottom: 2px solid var(--border-dark); }
    .mp-chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .mp-chip { font-family: var(--font-body); font-size: 13px; border: 2px solid var(--border-dark); background: var(--surface-color); color: var(--text-main); padding: 6px 12px; }
    button.mp-chip { cursor: pointer; font-weight: 700; }
    button.mp-chip:hover { background: var(--accent-color); border-color: var(--accent-color); color: #fff; }
    .mp-actions { display: flex; flex-wrap: wrap; gap: 10px; margin: 18px 0 4px; }
    .mp-btn { display: inline-block; font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; text-decoration: none; cursor: pointer; border: 2px solid var(--border-dark); background: var(--border-dark); color: #fff; padding: 12px 16px; box-shadow: 4px 4px 0 var(--accent-color); transition: transform .2s ease, box-shadow .2s ease; }
    .mp-btn:hover { transform: translate(-2px, -2px); box-shadow: 6px 6px 0 var(--accent-color); color: #fff; }
    .mp-btn--alt { background: var(--surface-color); color: var(--text-main); box-shadow: 4px 4px 0 var(--border-dark); }
    .mp-btn--alt:hover { color: var(--text-main); box-shadow: 6px 6px 0 var(--border-dark); }
    @media (max-width: 599px) {
        .mp-overlay { align-items: flex-end; padding: 0; }
        .mp-box { width: 100%; max-height: 92vh; padding: 18px 18px calc(24px + env(safe-area-inset-bottom, 0px)); box-shadow: none; border-left: 0; border-right: 0; border-bottom: 0; }
        .mp-btn { flex: 1 1 100%; text-align: center; }
    }
</style>

<main>
    <section class="mu-hero">
        <div class="hero-bg-pattern"></div>
        <div class="mu-hero-content">
            <div class="mu-label">Lagu, Artis & Album</div>
            <div class="mu-title-wrapper">
                <h1 class="mu-title">Music<span class="accent">.</span></h1>
            </div>
            <p class="mu-subtitle">Daftar dengaran dan suara-suara favorit. Klik untuk lihat detailnya.</p>
        </div>
    </section>

    <div class="marquee-container">
        <div class="marquee-content">
            <?php for ($k = 0; $k < 8; $k++): ?>
                <span>Lagu</span> <span class="dot">✦</span>
                <span>Artis</span> <span class="dot">✦</span>
                <span>Album</span> <span class="dot">✦</span>
                <span>Favorit</span> <span class="dot">✦</span>
                <span>Music</span> <span class="dot">✦</span>
            <?php endfor; ?>
        </div>
    </div>
<script>
(function(){
  var t=document.querySelector('.marquee-content'); if(!t) return;
  var half=t.innerHTML, box=t.parentElement;
  t.innerHTML=half+half;
  while(t.scrollWidth/2 < box.clientWidth*1.2 && t.children.length<400){ t.innerHTML+=t.innerHTML; }
  function setSpeed(){
    var pxPerSec = Math.max(box.clientWidth/40, 20);
    t.style.animationDuration = ((t.scrollWidth/2)/pxPerSec) + 's';
  }
  setSpeed(); window.addEventListener('resize', setSpeed);
})();
</script>

    <?php
    music_section('Lagu Favorit', 'song', $all['song']);
    music_section('Artis Favorit', 'artist', $all['artist']);
    music_section('Album Favorit', 'album', $all['album']);
    if (!$has_any) echo '<p class="mu-empty">Belum ada daftar.</p>';
    ?>
</main>

<div class="mp-overlay" id="mpOverlay" hidden>
    <div class="mp-box" role="dialog" aria-modal="true" aria-labelledby="mpTitle">
        <button type="button" class="mp-close" id="mpClose" aria-label="Tutup">&times;</button>
        <div id="mpBody"></div>
    </div>
</div>

<script type="application/json" id="musicData"><?= $json ?></script>
<script>
    (function () {
        var D = []; try { D = JSON.parse(document.getElementById('musicData').textContent); } catch (e) {}
        var byId = {}, artistByName = {}, albumByTitle = {};
        function norm(s) { return String(s || '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim(); }
        function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
        function okUrl(u) { return /^https?:\/\//i.test(u || ''); }
        D.forEach(function (r) {
            byId[r.id] = r;
            if (r.type === 'artist') artistByName[norm(r.title)] = r;
            if (r.type === 'album') albumByTitle[norm(r.title)] = r;
        });
        var LABEL = { song: 'LAGU', artist: 'ARTIS', album: 'ALBUM' };

        var ov = document.getElementById('mpOverlay'), body = document.getElementById('mpBody'), stack = [];

        // Preview audio 30 detik
        var audio = null, audioUrl = '';
        function stopAudio() {
            if (audio) { audio.pause(); audio = null; }
            audioUrl = '';
            var b = body.querySelector('[data-play]'); if (b) b.textContent = '\u25B6 Putar preview 30 dtk';
        }
        function togglePlay(btn) {
            var url = btn.getAttribute('data-play');
            if (audio && audioUrl === url) { stopAudio(); return; }
            stopAudio();
            audio = new Audio(url); audioUrl = url;
            btn.textContent = '\u275A\u275A Hentikan preview';
            audio.addEventListener('ended', stopAudio);
            audio.play().catch(function () { stopAudio(); });
        }

        function chip(r) { return '<button type="button" class="mp-chip" data-open="' + r.id + '">' + esc(r.title) + '</button>'; }

        function render(r) {
            var h = '';
            if (stack.length > 1) h += '<button type="button" class="mp-back" id="mpBack">&larr; Kembali</button>';
            h += '<div class="mp-grid"><div class="mp-cover">' + (r.image_url ? '<img src="' + esc(r.image_url) + '" alt="" referrerpolicy="no-referrer" onerror="this.remove()">' : '') + '<span>' + esc(String(r.title).charAt(0).toUpperCase()) + '</span></div><div>';
            h += '<h2 class="mp-h" id="mpTitle">' + esc(r.title) + '</h2>';
            h += '<p class="mp-meta"><span class="mp-tag">' + LABEL[r.type] + ' #' + r.rank_no + '</span>' + [r.year, r.genre, r.type === 'artist' ? r.country : ''].filter(Boolean).map(esc).join(' &middot; ') + '</p>';

            if (r.type !== 'artist' && r.artist) {
                var a = artistByName[norm(r.artist)];
                h += '<div class="mp-sub">Artis</div><div class="mp-chips">' + (a ? chip(a) : '<span class="mp-chip">' + esc(r.artist) + '</span>') + '</div>';
            }
            if (r.type === 'song' && r.album) {
                var al = albumByTitle[norm(r.album)];
                h += '<div class="mp-sub">Album</div><div class="mp-chips">' + (al ? chip(al) : '<span class="mp-chip">' + esc(r.album) + '</span>') + '</div>';
            }
            if (r.description) h += '<div class="mp-sub">Tentang</div><p class="mp-desc">' + esc(r.description) + '</p>';
            if (r.note) h += '<p class="mp-note"><b>Catatanku</b>' + esc(r.note) + '</p>';

            if (r.type === 'artist') {
                var mine = D.filter(function (x) { return x.type !== 'artist' && norm(x.artist) === norm(r.title); });
                if (mine.length) h += '<div class="mp-sub">Favoritku dari artis ini</div><div class="mp-chips">' + mine.map(chip).join('') + '</div>';
            }

            var apple = okUrl(r.apple_url) ? r.apple_url : 'https://music.apple.com/search?term=' + encodeURIComponent((r.title + ' ' + (r.type === 'artist' ? '' : r.artist)).trim());
            h += '<div class="mp-actions"><a class="mp-btn" href="' + esc(apple) + '" target="_blank" rel="noopener">Dengarkan di Apple Music &nearr;</a>';
            if (r.type === 'song' && okUrl(r.preview_url)) h += '<button type="button" class="mp-btn mp-btn--alt" data-play="' + esc(r.preview_url) + '">\u25B6 Putar preview 30 dtk</button>';
            h += '</div></div></div>';
            body.innerHTML = h;
        }

        function open(r) {
            if (!r) return;
            stopAudio();
            stack.push(r); render(r);
            ov.hidden = false; document.body.style.overflow = 'hidden';
            ov.querySelector('.mp-box').scrollTop = 0;
            document.getElementById('mpClose').focus();
        }
        function close() { stopAudio(); ov.hidden = true; document.body.style.overflow = ''; stack = []; body.innerHTML = ''; }

        document.addEventListener('click', function (e) {
            var pl = e.target.closest('[data-play]');
            if (pl) { e.preventDefault(); togglePlay(pl); return; }
            var t = e.target.closest('[data-open]');
            if (t) { e.preventDefault(); open(byId[parseInt(t.getAttribute('data-open'), 10)]); return; }
            if (e.target.closest('#mpBack')) { stack.pop(); open(stack.pop()); return; }
            if (e.target === ov || e.target.closest('#mpClose')) close();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !ov.hidden) close();
            if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('.mu-card[data-open]')) { e.preventDefault(); open(byId[parseInt(e.target.getAttribute('data-open'), 10)]); }
        });
    })();
</script>

<?php include '../includes/footer.php'; ?>
