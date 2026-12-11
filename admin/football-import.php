<?php
// admin/football-import.php
// Import jadwal pertandingan dari file .ics (atau link kalender; CSV/Excel juga bisa).
// Alur: upload -> pratinjau (laga baru / sudah ada) -> klik Simpan. Tidak ada yang tersimpan sebelum konfirmasi.
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();
date_default_timezone_set('Asia/Jakarta');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

/* ------------------------------------------------------------------ parser */

function imp_header_key(string $h): string {
    $h = strtolower(trim($h));
    $h = preg_replace('/[^a-z0-9]+/', '', $h);
    $map = [
        'home' => ['home', 'hometeam', 'tuanrumah', 'kandang', 'timkandang', 'tim1'],
        'away' => ['away', 'awayteam', 'tamu', 'tandang', 'timtamu', 'tim2'],
        'match' => ['match', 'fixture', 'pertandingan', 'laga', 'event', 'summary', 'title'],
        'competition' => ['competition', 'kompetisi', 'league', 'liga', 'tournament', 'turnamen'],
        'venue' => ['venue', 'stadion', 'stadium', 'location', 'lokasi', 'tempat'],
        'datetime' => ['matchdate', 'datetime', 'tanggalwaktu', 'kickoff', 'waktu', 'start', 'startdate'],
        'date' => ['date', 'tanggal', 'tgl'],
        'time' => ['time', 'jam', 'pukul'],
    ];
    foreach ($map as $key => $aliases) if (in_array($h, $aliases, true)) return $key;
    return '';
}

// "Persib vs PSM", "Persib - PSM", "Persib v PSM" -> [home, away]
function imp_split_match(string $s): ?array {
    $s = trim(preg_replace('/^[^\p{L}\p{N}]+/u', '', $s)); // buang emoji di depan
    $s = preg_replace('/\s+(?:starting|starts)\s+in\s+\d+\s*\w+\s*$/iu', '', $s); // sisa pengingat kalender
    $s = trim(preg_replace('/\s*\(\s*\d+\s*[-–:]\s*\d+\s*\)\s*$/u', '', $s)); // buang skor di akhir, misal "(2-1)"
    if (preg_match('/^(.+?)\s+(?:vs\.?|v|-|–|—)\s+(.+)$/iu', $s, $m)) return [trim($m[1]), trim($m[2])];
    return null;
}

// "Estadio Bernabéu, Avenida de Concha Espina 1, Madrid, ESP" -> "Estadio Bernabéu" (nama stadion saja, tanpa alamat)
function imp_short_venue(string $v): string {
    $v = trim($v);
    if ($v === '') return '';
    $first = trim(explode(',', $v)[0]);
    return $first !== '' ? $first : $v;
}

function imp_excel_serial_to_dt(float $serial, DateTimeZone $tz): DateTime {
    $days = (int) floor($serial);
    $secs = (int) round(($serial - $days) * 86400);
    $dt = new DateTime('1899-12-30 00:00:00', $tz);
    return $dt->modify("+{$days} days")->modify("+{$secs} seconds");
}

function imp_parse_dt(string $v, DateTimeZone $tz): ?DateTime {
    $v = trim($v);
    if ($v === '') return null;
    if (preg_match('/^\d{4,6}(\.\d+)?$/', $v) && (float) $v > 20000 && (float) $v < 80000) return imp_excel_serial_to_dt((float) $v, $tz);
    // dd/mm/yyyy atau dd-mm-yyyy (+ jam) -> format Indonesia/Eropa (hari dulu)
    if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})(?:[ T]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $v, $m)) {
        $v = sprintf('%04d-%02d-%02d %02d:%02d:%02d', $m[3], $m[2], $m[1], $m[4] ?? 0, $m[5] ?? 0, $m[6] ?? 0);
    }
    try { return new DateTime($v, $tz); } catch (Throwable $e) { return null; }
}

function imp_read_csv(string $path): array {
    $raw = file_get_contents($path);
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    $first = strtok($raw, "\r\n");
    $delim = ',';
    $best = substr_count($first, ',');
    foreach ([';', "\t"] as $d) { $n = substr_count($first, $d); if ($n > $best) { $best = $n; $delim = $d; } }
    $rows = [];
    $fh = fopen('php://temp', 'r+'); fwrite($fh, $raw); rewind($fh);
    while (($r = fgetcsv($fh, 0, $delim)) !== false) {
        if ($r === [null] || (count($r) === 1 && trim((string) $r[0]) === '')) continue;
        $rows[] = array_map(fn($c) => trim((string) $c), $r);
    }
    fclose($fh);
    return $rows;
}

function imp_read_xlsx(string $path): array {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Server tidak mendukung .xlsx. Simpan file sebagai CSV lalu upload ulang.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('File Excel tidak bisa dibuka.');
    $shared = [];
    if (($x = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        $sx = simplexml_load_string($x);
        foreach ($sx->si as $si) {
            $t = '';
            if (isset($si->t)) $t = (string) $si->t;
            else foreach ($si->r as $run) $t .= (string) $run->t;
            $shared[] = $t;
        }
    }
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheet === false) throw new RuntimeException('Sheet pertama tidak ditemukan.');
    $sx = simplexml_load_string($sheet);
    $rows = [];
    foreach ($sx->sheetData->row as $row) {
        $line = [];
        foreach ($row->c as $c) {
            $col = preg_replace('/\d+/', '', (string) $c['r']);
            $idx = 0;
            foreach (str_split($col) as $ch) $idx = $idx * 26 + (ord($ch) - 64);
            $idx--;
            $type = (string) $c['t'];
            if ($type === 's') $val = $shared[(int) $c->v] ?? '';
            elseif ($type === 'inlineStr') $val = (string) $c->is->t;
            else $val = (string) $c->v;
            $line[$idx] = trim($val);
        }
        if ($line) {
            $max = max(array_keys($line));
            $full = [];
            for ($i = 0; $i <= $max; $i++) $full[] = $line[$i] ?? '';
            $rows[] = $full;
        }
    }
    return $rows;
}

// Baris tabel -> daftar laga mentah [home, away, competition, venue, DateTime|null, adaJam(bool)]
function imp_table_to_matches(array $rows, DateTimeZone $tz): array {
    if (count($rows) < 2) throw new RuntimeException('File kosong atau tidak ada baris data.');
    $head = array_map('imp_header_key', $rows[0]);
    if (!in_array('datetime', $head, true) && !in_array('date', $head, true)) {
        throw new RuntimeException('Kolom tanggal tidak ketemu. Beri judul kolom seperti: home, away, competition, venue, date, time.');
    }
    $out = [];
    foreach (array_slice($rows, 1) as $r) {
        $g = [];
        foreach ($head as $i => $k) if ($k !== '' && !isset($g[$k])) $g[$k] = $r[$i] ?? '';
        $home = $g['home'] ?? ''; $away = $g['away'] ?? '';
        if (($home === '' || $away === '') && !empty($g['match']) && ($p = imp_split_match($g['match']))) [$home, $away] = $p;
        if ($home === '' || $away === '') continue;

        $dt = null; $hasTime = false;
        if (!empty($g['datetime'])) { $dt = imp_parse_dt($g['datetime'], $tz); $hasTime = $dt && $dt->format('H:i') !== '00:00'; }
        if (!$dt && !empty($g['date'])) {
            $d = imp_parse_dt($g['date'], $tz);
            if ($d) {
                $t = trim((string) ($g['time'] ?? ''));
                if ($t !== '' && preg_match('/^(\d{1,2})[:.](\d{2})/', $t, $m)) { $d->setTime((int) $m[1], (int) $m[2]); $hasTime = true; }
                elseif ($t !== '' && is_numeric($t) && (float) $t < 1) { $secs = (int) round((float) $t * 86400); $d->setTime(intdiv($secs, 3600), intdiv($secs % 3600, 60)); $hasTime = true; }
                $dt = $d;
            }
        }
        if (!$dt) continue;
        $out[] = [$home, $away, $g['competition'] ?? '', $g['venue'] ?? '', $dt, $hasTime];
    }
    return $out;
}

function imp_read_ics(string $path): array {
    $raw = str_replace(["\r\n", "\r"], "\n", file_get_contents($path));
    $raw = preg_replace("/\n[ \t]/", '', $raw); // unfold
    $out = [];
    foreach (preg_split('/BEGIN:VEVENT/', $raw) as $i => $blk) {
        if ($i === 0 || strpos($blk, 'DTSTART') === false) continue;
        $blk = explode('END:VEVENT', $blk)[0];
        $blk = preg_replace('/BEGIN:VALARM.*?END:VALARM/s', '', $blk); // alarm "Starting in 15 minutes" bukan bagian judul
        $f = [];
        foreach (explode("\n", $blk) as $line) {
            if (!preg_match('/^([A-Z\-]+)((?:;[^:]*)?):(.*)$/', $line, $m)) continue;
            if (isset($f[$m[1]])) continue; // nilai pertama yang dipakai
            $f[$m[1]] = ['params' => $m[2], 'val' => str_replace(['\\,', '\\;', '\\n', '\\N', '\\\\'], [',', ';', ' ', ' ', '\\'], $m[3])];
        }
        if (empty($f['SUMMARY']) || empty($f['DTSTART'])) continue;
        $p = imp_split_match($f['SUMMARY']['val']);
        if (!$p) continue;

        $v = trim($f['DTSTART']['val']); $dt = null; $hasTime = true;
        try {
            if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})Z$/', $v, $m)) {
                $dt = new DateTime("$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]", new DateTimeZone('UTC'));
                $dt->setTimezone(new DateTimeZone('Asia/Jakarta'));
            } elseif (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})$/', $v, $m)) {
                $zone = 'Asia/Jakarta';
                if (preg_match('/TZID=([^;:]+)/', $f['DTSTART']['params'], $z)) { try { new DateTimeZone($z[1]); $zone = $z[1]; } catch (Throwable $e) {} }
                $dt = new DateTime("$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]", new DateTimeZone($zone));
                $dt->setTimezone(new DateTimeZone('Asia/Jakarta'));
            } elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m)) {
                $dt = new DateTime("$m[1]-$m[2]-$m[3] 00:00:00", new DateTimeZone('Asia/Jakarta')); $hasTime = false;
            }
        } catch (Throwable $e) { $dt = null; }
        if (!$dt) continue;
        // Nama kompetisi: FotMob menaruhnya setelah link di DESCRIPTION ("https://... Premier League")
        $comp = '';
        if (!empty($f['DESCRIPTION']['val']) && preg_match('#https?://\S+\s+(.+)$#u', trim($f['DESCRIPTION']['val']), $cm)) {
            $comp = trim($cm[1]);
        }
        $out[] = [$p[0], $p[1], $comp, imp_short_venue($f['LOCATION']['val'] ?? ''), $dt, $hasTime];
    }
    if (!$out) throw new RuntimeException('Tidak ada laga yang terbaca di file .ics (format judul harus "Tim A vs Tim B" atau "Tim A - Tim B").');
    return $out;
}

// Unduh file kalender dari link (https:// atau webcal://) ke file sementara. Mengembalikan path file sementara.
function imp_fetch_url(string $url): string {
    $url = preg_replace('#^webcals?://#i', 'https://', trim($url));
    if (!preg_match('#^https?://#i', $url)) throw new RuntimeException('Link harus diawali https:// atau webcal://.');
    $parts = parse_url($url);
    $host = $parts['host'] ?? '';
    if ($host === '') throw new RuntimeException('Link tidak valid.');
    if (isset($parts['port']) && !in_array((int) $parts['port'], [80, 443], true)) throw new RuntimeException('Link tidak diizinkan.');
    // tolak alamat internal (admin saja yang bisa pakai, tapi tetap dijaga)
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
    if (!$ips) throw new RuntimeException('Alamat link tidak ditemukan. Cek lagi linknya.');
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) throw new RuntimeException('Link ke alamat internal tidak diizinkan.');
    }
    if (!function_exists('curl_init')) throw new RuntimeException('Server tidak mendukung unduh dari link. Upload file .ics saja.');

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_MAXFILESIZE    => 2 * 1024 * 1024,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; Frihantara-Import/1.0)',
        CURLOPT_HTTPHEADER     => ['Accept: text/calendar, text/plain, */*'],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false || $code === 0) throw new RuntimeException('Server tidak bisa mengambil link itu (koneksi keluar mungkin diblokir hosting). Upload file .ics dari laptop saja.');
    if ($code !== 200) throw new RuntimeException("Link ditolak (HTTP $code). Coba unduh filenya dari laptop lalu upload.");
    if (strlen($body) > 2 * 1024 * 1024) throw new RuntimeException('Isi link terlalu besar (maksimal 2 MB).');
    if (stripos(ltrim($body), 'BEGIN:VCALENDAR') !== 0) throw new RuntimeException('Isi link bukan file kalender (.ics).');

    $tmp = tempnam(sys_get_temp_dir(), 'fbics');
    if ($tmp === false || file_put_contents($tmp, $body) === false) throw new RuntimeException('Gagal menyimpan file sementara.');
    return $tmp;
}

/* ------------------------------------------------------------------ alur */

$error = '';
$notice = '';
$preview = null;

// Langkah 2: konfirmasi simpan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    $rows = $_SESSION['fb_import_rows'] ?? [];
    unset($_SESSION['fb_import_rows']);
    if (!$rows) {
        $error = 'Data pratinjau sudah kedaluwarsa. Upload ulang filenya.';
    } else {
        $ins = $pdo->prepare("INSERT INTO football_matches (home_team, away_team, competition, venue, match_date, match_time, status) VALUES (?, ?, ?, ?, ?, '00:00:00', 'scheduled')");
        $added = 0;
        try {
            $pdo->beginTransaction();
            foreach ($rows as $r) {
                if ($r['status'] !== 'baru') continue;
                $ins->execute([$r['home'], $r['away'], $r['competition'], $r['venue'], $r['when']]);
                $added++;
            }
            $pdo->commit();
            $notice = "Selesai: $added laga baru disimpan.";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Gagal menyimpan: ' . $e->getMessage();
        }
    }
}

// Langkah 1: upload & pratinjau
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview'])) {
    try {
        $link = trim((string) ($_POST['ics_url'] ?? ''));
        $hasFile = !empty($_FILES['file']['tmp_name']) && $_FILES['file']['error'] === UPLOAD_ERR_OK;
        if (!$hasFile && $link === '') throw new RuntimeException('Pilih file atau tempel link kalender dulu.');
        $tz = new DateTimeZone('Asia/Jakarta'); // untuk CSV/Excel; .ics sudah membawa zona waktunya

        if ($hasFile) {
            if ($_FILES['file']['size'] > 2 * 1024 * 1024) throw new RuntimeException('File terlalu besar (maksimal 2 MB).');
            $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
            if ($ext === 'ics') $raw = imp_read_ics($_FILES['file']['tmp_name']);
            elseif ($ext === 'xlsx') $raw = imp_table_to_matches(imp_read_xlsx($_FILES['file']['tmp_name']), $tz);
            elseif (in_array($ext, ['csv', 'txt'], true)) $raw = imp_table_to_matches(imp_read_csv($_FILES['file']['tmp_name']), $tz);
            else throw new RuntimeException('Format belum didukung. Pakai .csv, .xlsx, atau .ics.');
        } else {
            $tmpIcs = imp_fetch_url($link);
            try { $raw = imp_read_ics($tmpIcs); } finally { @unlink($tmpIcs); }
        }

        $filter = trim((string) ($_POST['team'] ?? ''));
        $defComp = '';
        $onlyFuture = !empty($_POST['only_future']);
        $jkt = new DateTimeZone('Asia/Jakarta');
        $existing = $pdo->query("SELECT id, home_team, away_team, match_date FROM football_matches")->fetchAll();
        $now = time();

        $preview = [];
        foreach ($raw as [$home, $away, $comp, $venue, $dt, $hasTime]) {
            $dt->setTimezone($jkt);
            if ($filter !== '') {
                $nf = fb_sync_norm($filter);
                if (strpos(fb_sync_norm($home), $nf) === false && strpos(fb_sync_norm($away), $nf) === false) continue;
            }
            $when = $hasTime ? $dt->format('Y-m-d H:i:s') : $dt->format('Y-m-d') . ' 00:00:00';
            $ts = $dt->getTimestamp();
            $status = 'baru';
            if ($onlyFuture && $ts < $now - 3 * 3600) $status = 'lewat';
            elseif (fb_sync_find($existing, $home, $away, $ts) !== null) $status = 'ada';
            // hindari dobel di dalam file itu sendiri
            foreach ($preview as $p) if ($p['status'] === 'baru' && $status === 'baru' && fb_sync_same_team($p['home'], $home) && fb_sync_same_team($p['away'], $away) && abs(strtotime($p['when']) - $ts) <= 30 * 86400) { $status = 'ada'; break; }
            $preview[] = [
                'home' => $home, 'away' => $away,
                'competition' => $comp !== '' ? $comp : ($defComp !== '' ? $defComp : 'Pertandingan'),
                'venue' => $venue !== '' ? $venue : 'Kandang ' . $home,
                'when' => $when, 'hasTime' => $hasTime, 'status' => $status,
            ];
        }
        usort($preview, fn($a, $b) => strcmp($a['when'], $b['when']));
        if (!$preview) throw new RuntimeException('Tidak ada laga yang cocok dengan filter tim. Cek lagi nama timnya.');
        $_SESSION['fb_import_rows'] = $preview;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $preview = null;
    }
}

require_once 'includes/header.php';
require_once 'includes/wp.php';

$cnt = ['baru' => 0, 'ada' => 0, 'lewat' => 0];
if ($preview) foreach ($preview as $p) $cnt[$p['status']]++;
?>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Import Jadwal Bola</h1>
        <a href="football.php#jadwal" class="wpa-btn wpa-btn--sm">Kembali</a>
    </div>

    <?php if ($notice): ?><p class="wpa-muted" style="margin:0 0 12px;"><strong><?= htmlspecialchars($notice) ?></strong> <a href="football.php#jadwal">Lihat jadwal</a></p><?php endif; ?>
    <?php if ($error): ?><p style="margin:0 0 12px;color:#b00020;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

<?php if (!$preview): ?>

    <form method="post" enctype="multipart/form-data" class="wpa-narrow">
        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Jadwal Bola</h2></div>
            <div class="wpa-box__body">
                <div class="wpa-field">
                    <label class="wpa-label" for="file">File kalender (.ics)</label>
                    <input type="file" name="file" id="file" accept=".ics,.csv,.xlsx,.txt" class="wpa-input">
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="ics_url">Atau link kalender</label>
                    <input type="text" name="ics_url" id="ics_url" inputmode="url" autocapitalize="off" autocomplete="off" class="wpa-input" placeholder="https://.../team/10260.ics">
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="team">Hanya tim (opsional)</label>
                    <input type="text" name="team" id="team" class="wpa-input" placeholder="Persib">
                </div>
                <label class="wpa-check">
                    <input type="checkbox" name="only_future" value="1" checked>
                    <span><strong>Lewati yang sudah lewat</strong></span>
                </label>
            </div>
        </div>
        <div class="wpa-formbar">
            <a href="football.php#jadwal" class="wpa-btn">Batal</a>
            <button type="submit" name="preview" value="1" class="wpa-btn wpa-btn--primary">Lihat Pratinjau</button>
        </div>
    </form>

<?php else: ?>

    <form method="post" class="wpa-narrow">
        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2"><?= $cnt['baru'] ?> laga baru</h2></div>
            <div class="wpa-box__body">
                <?php foreach ($preview as $p): ?>
                <?php $badge = ['baru' => 'wpa-badge wpa-badge--today', 'ada' => 'wpa-badge', 'lewat' => 'wpa-badge wpa-badge--done'][$p['status']]; ?>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid rgba(128,128,128,.2);<?= $p['status'] !== 'baru' ? 'opacity:.5;' : '' ?>">
                    <div style="min-width:0;">
                        <strong><?= htmlspecialchars($p['home']) ?></strong> <span class="wpa-vs">vs</span> <strong><?= htmlspecialchars($p['away']) ?></strong>
                        <div class="wpa-muted wpa-small"><?= htmlspecialchars(date('d M, H:i', strtotime($p['when']))) ?></div>
                    </div>
                    <?php if ($p['status'] !== 'baru'): ?><span class="<?= $badge ?>"><?= $p['status'] === 'ada' ? 'Ada' : 'Lewat' ?></span><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="wpa-formbar">
            <a href="football-import.php" class="wpa-btn">Batal</a>
            <?php if ($cnt['baru'] > 0): ?><button type="submit" name="confirm" value="1" class="wpa-btn wpa-btn--primary">Simpan <?= $cnt['baru'] ?> Laga</button><?php endif; ?>
        </div>
    </form>

<?php endif; ?>

</div>

<?php require_once 'includes/footer.php'; ?>