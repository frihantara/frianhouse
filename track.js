/* track.js (taruh di ROOT website). Pasang di halaman artikel:
   <script src="/track.js" data-post-id="<?= (int)$post['id'] ?>" defer></script>

   Tombol share: beri atribut data-share="whatsapp" (atau facebook, x, telegram, linkedin, threads, instagram, copy).
   Link ke wa.me / facebook.com/sharer / twitter.com/intent / t.me/share dikenali otomatis. */
(function () {
  var s = document.currentScript;
  var id = s && s.getAttribute('data-post-id');
  if (!id) return;
  var ep = s.getAttribute('data-endpoint') || '/track.php';

  function send(data) {
    data.post_id = id;
    var body = new URLSearchParams(data);
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(ep, body)) return;
      fetch(ep, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin' });
    } catch (e) {}
  }

  // 1) Kunjungan (sekali per buka halaman, hanya kalau tab benar-benar dilihat)
  function view() { send({ type: 'view', ref: document.referrer || '' }); }
  if (document.visibilityState === 'visible') view();
  else document.addEventListener('visibilitychange', function f() {
    if (document.visibilityState === 'visible') { document.removeEventListener('visibilitychange', f); view(); }
  });

  // 2) Klik share
  var hosts = [
    ['wa.me', 'whatsapp'], ['whatsapp.com', 'whatsapp'], ['facebook.com', 'facebook'],
    ['twitter.com', 'x'], ['x.com', 'x'], ['t.me', 'telegram'], ['telegram.me', 'telegram'],
    ['linkedin.com', 'linkedin'], ['threads.net', 'threads']
  ];
  document.addEventListener('click', function (e) {
    var el = e.target.closest && e.target.closest('[data-share], a[href]');
    if (!el) return;
    var p = el.getAttribute('data-share');
    if (!p && el.tagName === 'A') {
      var h = '';
      try { h = new URL(el.href, location.href).hostname.replace(/^www\./, ''); } catch (x) {}
      if (!h || h === location.hostname.replace(/^www\./, '')) return;
      if (!/share|sharer|intent|send|text=|\?u=|url=/i.test(el.href)) return;
      for (var i = 0; i < hosts.length; i++) if (h === hosts[i][0] || h.slice(-hosts[i][0].length - 1) === '.' + hosts[i][0]) { p = hosts[i][1]; break; }
    }
    if (p) send({ type: 'share', platform: p });
  }, true);

  // Tombol "Bagikan" bawaan HP (Web Share API)
  if (navigator.share) {
    var orig = navigator.share.bind(navigator);
    navigator.share = function () { send({ type: 'share', platform: 'native' }); return orig.apply(null, arguments); };
  }
})();
