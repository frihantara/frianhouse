<?php
// admin/includes/seo-panel.php
// Panel SEO yang dipakai bersama oleh post-create.php dan post-edit.php.
// Tidak ada input baru: Judul = judul SEO, Ringkasan = meta deskripsi, Slug = URL. Panel ini hanya
// menampilkan pratinjau Google + cek langsung dari isian yang sudah ada.
//
// Variabel opsional sebelum include:
//   $seo_has_cover  (bool)   artikel sudah punya cover sungguhan (bukan gambar acak)
//   $seo_orig_slug  (string) slug lama saat edit, untuk peringatan kalau URL diubah

require_once __DIR__ . '/../../includes/seo.php';

$seo_has_cover = !empty($seo_has_cover);
$seo_orig_slug = (string)($seo_orig_slug ?? '');
$seo_host = preg_replace('#^https?://#i', '', seo_base_url());
?>
<div class="seo-panel" id="seoPanel"
     data-site="<?= seo_h(SEO_SITE_NAME) ?>"
     data-host="<?= seo_h($seo_host) ?>"
     data-blog="<?= seo_h(trim(SEO_BLOG_PATH, '/')) ?>"
     data-orig-slug="<?= seo_h($seo_orig_slug) ?>"
     data-has-cover="<?= $seo_has_cover ? '1' : '0' ?>">

    <div class="seo-head">
        <span class="wpa-label" style="margin:0;">Pratinjau Google &amp; Cek SEO</span>
        <span class="seo-score" id="seoScore">-</span>
    </div>

    <div class="seo-serp" aria-label="Pratinjau hasil pencarian Google">
        <div class="seo-serp__url" id="serpUrl"></div>
        <div class="seo-serp__title" id="serpTitle"></div>
        <div class="seo-serp__desc" id="serpDesc"></div>
    </div>

    <ul class="seo-list" id="seoList"></ul>

    <p class="wpa-help">Judul, Ringkasan, dan Slug di atas sekaligus dipakai sebagai judul SEO, meta deskripsi, dan URL. Cukup diisi sekali.</p>
</div>

<style>
    .seo-panel { margin-top: 6px; padding-top: 18px; border-top: 1px dashed rgba(128,128,128,.5); }
    .seo-head { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 12px; }
    .seo-score { font-size: 12px; font-weight: 700; padding: 3px 10px; border: 2px solid currentColor; border-radius: 999px; white-space: nowrap; }
    .seo-score.good { color: #15803d; }
    .seo-score.mid  { color: #b45309; }
    .seo-score.low  { color: #b91c1c; }
    .seo-serp { background: #fff; color: #202124; border: 1px solid #dadce0; border-radius: 8px; padding: 14px 16px; margin-bottom: 14px; font-family: Arial, sans-serif; }
    .seo-serp__url { font-size: 12px; color: #4d5156; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .seo-serp__title { font-size: 19px; line-height: 1.3; color: #1a0dab; margin: 3px 0 4px; overflow-wrap: anywhere; }
    .seo-serp__desc { font-size: 13px; line-height: 1.5; color: #4d5156; overflow-wrap: anywhere; }
    .seo-list { list-style: none; margin: 0 0 10px; padding: 0; display: grid; gap: 7px; }
    .seo-list li { display: flex; gap: 9px; align-items: flex-start; font-size: 13px; line-height: 1.45; }
    .seo-dot { flex: 0 0 auto; width: 10px; height: 10px; border-radius: 50%; margin-top: 5px; background: #9ca3af; }
    .seo-ok .seo-dot   { background: #16a34a; }
    .seo-warn .seo-dot { background: #d97706; }
    .seo-bad .seo-dot  { background: #dc2626; }
    .seo-count { display: block; margin-top: 5px; font-size: 12px; opacity: .75; }
    .seo-count.ok   { color: #15803d; opacity: 1; }
    .seo-count.warn { color: #b45309; opacity: 1; }
</style>

<script>
(function () {
    var panel = document.getElementById('seoPanel');
    if (!panel) return;

    function init() {
        var $ = function (id) { return document.getElementById(id); };
        var title = $('title'), slug = $('slug'), excerpt = $('excerpt');
        var coverFile = $('cover_file'), coverUrl = $('cover_url');
        var site = panel.dataset.site, host = panel.dataset.host, blog = panel.dataset.blog;
        var orig = panel.dataset.origSlug || '', hasCover0 = panel.dataset.hasCover === '1';

        // Penghitung karakter di bawah Judul & Ringkasan (tanpa ubah markup form)
        function addCounter(el) {
            var s = document.createElement('small');
            s.className = 'seo-count';
            el.insertAdjacentElement('afterend', s);
            return s;
        }
        var cT = addCounter(title), cD = addCounter(excerpt);

        function clean(s) { return (s || '').replace(/\s+/g, ' ').trim(); }
        function cut(s, n) {
            s = clean(s);
            if (s.length <= n) return s;
            var c = s.slice(0, n - 1), i = c.lastIndexOf(' ');
            if (i > n * 0.6) c = c.slice(0, i);
            return c.replace(/[\s,.;:\-]+$/, '') + '\u2026';
        }
        // Sama dengan seo_slugify() di server
        function slugify(t) {
            t = (t || '').toLowerCase();
            if (t.normalize) t = t.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            return t.replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80).replace(/-+$/, '');
        }
        function stats() {
            var q = window.quill;
            if (!q) return { words: 0, heads: 0 };
            var words = (q.getText().trim().match(/\S+/g) || []).length;
            return { words: words, heads: q.root.querySelectorAll('h2, h3').length };
        }

        function update() {
            var t = clean(title.value), d = clean(excerpt.value);
            var sl = slugify(slug.value || title.value);
            var st = stats();
            var items = [];
            var add = function (s, text) { items.push({ s: s, t: text }); };

            // Judul
            var tl = t.length;
            cT.textContent = tl + ' / 60 karakter';
            cT.className = 'seo-count ' + ((tl >= 30 && tl <= 60) ? 'ok' : 'warn');
            if (!tl) add('bad', 'Judul belum diisi.');
            else if (tl < 30) add('warn', 'Judul terlalu pendek (' + tl + '). Ideal 30-60 karakter.');
            else if (tl > 60) add('warn', 'Judul ' + tl + ' karakter, berisiko terpotong di Google. Ideal 30-60.');
            else add('ok', 'Panjang judul pas (' + tl + ' karakter).');

            // Ringkasan = meta deskripsi
            var dl = d.length;
            cD.textContent = dl + ' / 160 karakter (dipakai sebagai meta deskripsi)';
            cD.className = 'seo-count ' + ((dl >= 110 && dl <= 160) ? 'ok' : 'warn');
            if (!dl) add('bad', 'Ringkasan kosong. Ini dipakai sebagai meta deskripsi di Google.');
            else if (dl < 110) add('warn', 'Ringkasan terlalu pendek (' + dl + '). Ideal 110-160 karakter.');
            else if (dl > 160) add('warn', 'Ringkasan ' + dl + ' karakter, akan terpotong di Google. Ideal 110-160.');
            else add('ok', 'Panjang ringkasan pas (' + dl + ' karakter).');

            // Slug
            if (!sl) add('bad', 'Slug kosong.');
            else if (sl.length > 75) add('warn', 'Slug terlalu panjang (' + sl.length + '). Persingkat jadi beberapa kata kunci.');
            else add('ok', 'Slug rapi dan singkat.');
            if (orig && sl && sl !== orig) add('warn', 'Slug diubah dari "' + orig + '". Link lama akan jadi 404 dan peringkat bisa turun.');

            // Isi
            if (st.words < 300) add('warn', 'Isi masih tipis (' + st.words + ' kata). Usahakan minimal 300 kata.');
            else add('ok', 'Panjang isi cukup (' + st.words + ' kata).');
            if (st.words >= 300) {
                if (st.heads === 0) add('warn', 'Belum ada subjudul (H2/H3). Pecah isi dengan subjudul agar mudah dipindai.');
                else add('ok', 'Ada ' + st.heads + ' subjudul (H2/H3).');
            }

            // Cover
            var hasCover = hasCover0 || (coverFile && coverFile.files && coverFile.files.length > 0) || (coverUrl && coverUrl.value.trim() !== '');
            if (!hasCover) add('warn', 'Belum ada cover sendiri. Gambar acak kurang relevan untuk SEO dan tampilan saat dibagikan.');
            else add('ok', 'Cover tersedia untuk tampilan share (WhatsApp, Facebook, dll).');

            // Render checklist
            var ok = items.filter(function (i) { return i.s === 'ok'; }).length;
            $('seoList').innerHTML = items.map(function (i) {
                return '<li class="seo-' + i.s + '"><span class="seo-dot"></span><span>' +
                    i.t.replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</span></li>';
            }).join('');
            var ratio = ok / items.length;
            var sc = $('seoScore');
            sc.textContent = 'SEO ' + ok + '/' + items.length;
            sc.className = 'seo-score ' + (ratio >= 0.85 ? 'good' : (ratio >= 0.6 ? 'mid' : 'low'));

            // Pratinjau Google (aturan judul sama dengan server)
            var full = (t || 'Judul artikel') + ' | ' + site;
            if (full.length > 65) full = t || 'Judul artikel';
            $('serpUrl').textContent = host + ' \u203A ' + blog + ' \u203A ' + (sl || 'url-artikel');
            $('serpTitle').textContent = cut(full, 60);
            $('serpDesc').textContent = d ? cut(d, 160) : 'Ringkasan artikel akan tampil di sini.';
        }

        // setTimeout supaya slug otomatis di halaman create sudah terisi sebelum dibaca
        var sched = function () { setTimeout(update, 0); };
        [title, slug, excerpt, coverUrl].forEach(function (el) { if (el) el.addEventListener('input', sched); });
        if (coverFile) coverFile.addEventListener('change', sched);
        if (window.quill) window.quill.on('text-change', sched);
        update();
    }

    // Jalan setelah Quill selesai dibuat (script Quill ada di bawah halaman)
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
</script>
