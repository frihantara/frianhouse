<?php
// admin/f1-import.php
// Import kalender F1 dari file .ics (atau link kalender; CSV/Excel juga bisa).
// Alur: upload -> pratinjau berbentuk form seperti f1-race.php (bisa diedit) -> Simpan.
// Tidak ada yang tersimpan sebelum konfirmasi.
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();
date_default_timezone_set('Asia/Jakarta');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

/* ---- parser ---- */

const F1IMP_SESSIONS = [
    'fp1' => 'FP1', 'fp2' => 'FP2', 'fp3' => 'FP3',
    'sprint_quali' => 'Sprint Quali', 'sprint' => 'Sprint',
    'quali' => 'Quali', 'race' => 'Race',
];

function f1imp_header_key(string $h): string {
    $h = strtolower(trim($h));
    $h = preg_replace('/[^a-z0-9]+/', '', $h);
    $map = [
        'grand_prix'   => ['grandprix', 'gp', 'namagp', 'namabalapan', 'racename', 'event', 'name', 'nama'],
        'circuit'      => ['circuit', 'sirkuit', 'track', 'venue', 'location', 'lokasi'],
        'country'      => ['country', 'negara'],
        'is_sprint'    => ['issprint', 'sprintweekend', 'weekendsprint'],
        'fp1'          => ['fp1', 'p1', 'practice1', 'freepractice1', 'latihan1', 'fp1time'],
        'fp2'          => ['fp2', 'p2', 'practice2', 'freepractice2', 'latihan2', 'fp2time'],
        'fp3'          => ['fp3', 'p3', 'practice3', 'freepractice3', 'latihan3', 'fp3time'],
        'sprint_quali' => ['sprintquali', 'sprintqualifying', 'sprintshootout', 'sq', 'sprintqualitime'],
        'sprint'       => ['sprint', 'sprinttime', 'sprintrace'],
        'quali'        => ['quali', 'qualifying', 'kualifikasi', 'qualitime', 'qualifyingtime'],
        'race'         => ['race', 'racetime', 'balapan', 'waktubalapan', 'mainrace'],
    ];
    foreach ($map as $key => $aliases) if (in_array($h, $aliases, true)) return $key;
    return '';
}

// Label sesi ("Practice 1", "FP2", "Sprint Qualifying", "Race", ...) -> kunci kolom, atau null kalau bukan label sesi
function f1imp_session_key(string $label): ?string {
    $l = strtolower(trim(preg_replace('/\s+/u', ' ', $label)));
    if ($l === '') return null;
    if (preg_match('/^sprint\s*(?:qualifying|qualification|shootout|quali)$/', $l)) return 'sprint_quali';
    if (preg_match('/^(?:free\s+)?practice\s*([123])$/', $l, $m)) return 'fp' . $m[1];
    if (preg_match('/^fp\s*([123])$/', $l, $m)) return 'fp' . $m[1];
    if (preg_match('/^p([123])$/', $l, $m)) return 'fp' . $m[1];
    if (preg_match('/^sprint(?:\s*race)?$/', $l)) return 'sprint';
    if (preg_match('/^(?:qualifying|qualification|quali)$/', $l)) return 'quali';
    if (preg_match('/^(?:(?:the|main)\s+)?(?:grand\s*prix\s*)?race$|^grand\s*prix$/', $l)) return 'race';
    return null;
}

// Nama GP disederhanakan untuk perbandingan (tanpa "Formula 1", tahun, "Grand Prix", spasi, aksen)
function f1imp_norm(string $s): string {
    $s = strtolower($s);
    if (function_exists('iconv')) { $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s); if ($t !== false) $s = $t; }
    $s = preg_replace('/formula\s*(?:1|one)|\bf1\b|grand\s*prix|\bgp\b|\b(?:19|20)\d{2}\b/', ' ', $s);
    return preg_replace('/[^a-z0-9]+/', '', $s);
}

function f1imp_same_gp(string $a, string $b): bool {
    $na = f1imp_norm($a); $nb = f1imp_norm($b);
    if ($na === '' || $nb === '') return false;
    if ($na === $nb) return true;
    return min(strlen($na), strlen($nb)) >= 4 && (strpos($na, $nb) !== false || strpos($nb, $na) !== false);
}

// "Formula 1 Singapore Grand Prix 2026" / "GP Singapura" -> "Singapore GP" / "Singapura GP"
function f1imp_clean_gp(string $s): string {
    $s = trim(preg_replace('/^[^\p{L}\p{N}]+/u', '', $s));
    $s = preg_replace('/^(?:formula\s*(?:1|one)|f1)\b\s*[:\-–—]?\s*/iu', '', $s);
    $s = preg_replace('/\b(?:19|20)\d{2}\b/u', ' ', $s);
    $s = preg_replace('/\bgrand\s*prix\b/iu', 'GP', $s);
    $s = trim(preg_replace('/\s+/u', ' ', $s), " -–—:|,");
    if ($s === '') return '';
    if ($s === mb_strtoupper($s, 'UTF-8')) $s = mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
    if (preg_match('/^GP\s+(.+)$/iu', $s, $m)) $s = trim($m[1]) . ' GP';            // "GP Singapura" -> "Singapura GP"
    elseif (!preg_match('/\bGP\b/iu', $s)) $s .= ' GP';                              // "Singapore" -> "Singapore GP"
    return preg_replace('/\bgp\b/iu', 'GP', $s);
}

// Nama GP -> negara (Inggris, sama seperti isian di f1-race). Kalau tidak dikenal, pakai nama depan GP-nya.
function f1imp_country_from_gp(string $gp): string {
    $b = trim(preg_replace('/\s+/u', ' ', preg_replace('/\bgp\b|grand\s*prix/iu', ' ', mb_strtolower($gp, 'UTF-8'))));
    if ($b === '') return '';
    $map = [
        'australian' => 'Australia', 'chinese' => 'China', 'japanese' => 'Japan', 'saudi arabian' => 'Saudi Arabia', 'saudi' => 'Saudi Arabia',
        'miami' => 'United States', 'las vegas' => 'United States', 'united states' => 'United States', 'american' => 'United States', 'us' => 'United States',
        'emilia romagna' => 'Italy', 'emilia-romagna' => 'Italy', 'san marino' => 'Italy', 'italian' => 'Italy',
        'canadian' => 'Canada', 'spanish' => 'Spain', 'madrid' => 'Spain', 'barcelona' => 'Spain', 'austrian' => 'Austria',
        'british' => 'United Kingdom', 'belgian' => 'Belgium', 'hungarian' => 'Hungary', 'dutch' => 'Netherlands',
        'mexican' => 'Mexico', 'mexico city' => 'Mexico', 'brazilian' => 'Brazil', 'sao paulo' => 'Brazil', 'são paulo' => 'Brazil',
        'abu dhabi' => 'United Arab Emirates', 'portuguese' => 'Portugal', 'french' => 'France', 'german' => 'Germany', 'turkish' => 'Turkey',
    ];
    return $map[$b] ?? mb_convert_case($b, MB_CASE_TITLE, 'UTF-8');
}

// Judul event kalender -> [nama GP, kunci sesi]. Sesi dicari di mana saja dalam judul, sisanya dianggap nama GP.
// Contoh yang terbaca: "Singapore Grand Prix - FP1", "Practice 1 (Singapore GP)", "F1: Singapore GP Qualifying", "Singapura GP - Balapan"
function f1imp_split_summary(string $s): ?array {
    $s = trim(preg_replace('/^[^\p{L}\p{N}]+/u', '', $s));
    $s = preg_replace('/\s+(?:starting|starts)\s+in\s+\d+\s*\w+\s*$/iu', '', $s); // sisa pengingat kalender
    $pats = [   // urutan penting: sprint quali sebelum sprint, sprint sebelum quali
        'sprint_quali' => '/\bsprint\s*(?:qualifying|qualification|shootout|quali)\b|\bsq\b/iu',
        'sprint'       => '/\bsprint(?:\s*race)?\b/iu',
        'fp'           => '/\b(?:free\s+)?practice\s*([123])\b|\bfp\s*([123])\b|\blatihan(?:\s+bebas)?\s*([123])\b/iu',
        'quali'        => '/\b(?:qualifying|qualification|quali|kualifikasi)\b/iu',
        'race'         => '/\b(?:main\s+)?(?:race|balapan)\b/iu',
    ];
    foreach ($pats as $name => $re) {
        if (!preg_match($re, $s, $m)) continue;
        $key = $name;
        if ($name === 'fp') $key = 'fp' . (($m[1] ?? '') !== '' ? $m[1] : ((($m[2] ?? '') !== '') ? $m[2] : ($m[3] ?? '')));
        $rest = preg_replace($re, ' ', $s, 1);
        $rest = trim(preg_replace('/[()\[\]|]/u', ' ', $rest));
        $rest = trim(preg_replace('/\s+/u', ' ', $rest), " -–—:,");
        $gp = f1imp_clean_gp($rest);
        return $gp !== '' && $rest !== '' ? [$gp, $key] : null;
    }
    // Judul hanya nama GP tanpa label sesi -> dianggap balapan utama
    if (preg_match('/grand\s*prix|\bgp\b/iu', $s)) return [f1imp_clean_gp($s), 'race'];
    return null;
}

function f1imp_excel_serial_to_dt(float $serial, DateTimeZone $tz): DateTime {
    $days = (int) floor($serial);
    $secs = (int) round(($serial - $days) * 86400);
    $dt = new DateTime('1899-12-30 00:00:00', $tz);
    return $dt->modify("+{$days} days")->modify("+{$secs} seconds");
}

function f1imp_parse_dt(string $v, DateTimeZone $tz): ?DateTime {
    $v = trim($v);
    if ($v === '') return null;
    if (preg_match('/^\d{4,6}(\.\d+)?$/', $v) && (float) $v > 20000 && (float) $v < 80000) return f1imp_excel_serial_to_dt((float) $v, $tz);
    // dd/mm/yyyy atau dd-mm-yyyy (+ jam) -> format Indonesia/Eropa (hari dulu)
    if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})(?:[ T]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $v, $m)) {
        $v = sprintf('%04d-%02d-%02d %02d:%02d:%02d', $m[3], $m[2], $m[1], $m[4] ?? 0, $m[5] ?? 0, $m[6] ?? 0);
    }
    try { return new DateTime($v, $tz); } catch (Throwable $e) { return null; }
}

function f1imp_read_csv(string $path): array {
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

function f1imp_read_xlsx(string $path): array {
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

// Baris tabel -> daftar balapan mentah: [grand_prix, circuit, country, is_sprint, sessions[kunci => DateTime|null]]
function f1imp_table_to_races(array $rows, DateTimeZone $tz): array {
    if (count($rows) < 2) throw new RuntimeException('File kosong atau tidak ada baris data.');
    $head = array_map('f1imp_header_key', $rows[0]);
    if (!in_array('grand_prix', $head, true) || !in_array('race', $head, true)) {
        throw new RuntimeException('Kolom wajib tidak ketemu. Minimal ada kolom: grand_prix dan race (jam balapan). Kolom lain: circuit, country, fp1, fp2, fp3, quali, sprint_quali, sprint.');
    }
    $out = [];
    foreach (array_slice($rows, 1) as $r) {
        $g = [];
        foreach ($head as $i => $k) if ($k !== '' && !isset($g[$k])) $g[$k] = $r[$i] ?? '';
        $gp = trim((string) ($g['grand_prix'] ?? ''));
        if ($gp === '') continue;
        $sess = [];
        foreach (array_keys(F1IMP_SESSIONS) as $k) {
            $sess[$k] = !empty($g[$k]) ? f1imp_parse_dt($g[$k], $tz) : null;
        }
        if (!$sess['race']) continue;
        $flag = strtolower(trim((string) ($g['is_sprint'] ?? '')));
        $isSprint = $sess['sprint'] || $sess['sprint_quali'] || in_array($flag, ['1', 'y', 'ya', 'yes', 'true', 'sprint', 'x'], true);
        $out[] = ['grand_prix' => $gp, 'circuit' => trim((string) ($g['circuit'] ?? '')), 'country' => trim((string) ($g['country'] ?? '')), 'is_sprint' => $isSprint, 'sessions' => $sess];
    }
    if (!$out) throw new RuntimeException('Tidak ada balapan yang terbaca. Pastikan kolom grand_prix dan race terisi, dan jamnya berformat tanggal, misal 2026-11-08 20:00.');
    return $out;
}

// Satu field DTSTART -> DateTime WIB (hanya kalau ada jamnya)
function f1imp_ics_dt(array $field): ?DateTime {
    $v = trim($field['val']);
    try {
        if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})Z$/', $v, $m)) {
            $dt = new DateTime("$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]", new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone('Asia/Jakarta'));
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})$/', $v, $m)) {
            $zone = 'Asia/Jakarta';
            if (preg_match('/TZID=([^;:]+)/', $field['params'], $z)) { try { new DateTimeZone($z[1]); $zone = $z[1]; } catch (Throwable $e) {} }
            $dt = new DateTime("$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]", new DateTimeZone($zone));
            return $dt->setTimezone(new DateTimeZone('Asia/Jakarta'));
        }
    } catch (Throwable $e) {}
    return null; // tanggal tanpa jam tidak berguna untuk sesi F1
}

// File .ics: tiap sesi (FP1, Quali, Race, ...) adalah satu event; event satu akhir pekan digabung jadi satu balapan
function f1imp_read_ics(string $path): array {
    $raw = str_replace(["\r\n", "\r"], "\n", file_get_contents($path));
    $raw = preg_replace("/\n[ \t]/", '', $raw); // unfold
    $groups = [];
    foreach (preg_split('/BEGIN:VEVENT/', $raw) as $i => $blk) {
        if ($i === 0 || strpos($blk, 'DTSTART') === false) continue;
        $blk = explode('END:VEVENT', $blk)[0];
        $blk = preg_replace('/BEGIN:VALARM.*?END:VALARM/s', '', $blk);
        $f = [];
        foreach (explode("\n", $blk) as $line) {
            if (!preg_match('/^([A-Z\-]+)((?:;[^:]*)?):(.*)$/', $line, $m)) continue;
            if (isset($f[$m[1]])) continue;
            $f[$m[1]] = ['params' => $m[2], 'val' => str_replace(['\\,', '\\;', '\\n', '\\N', '\\\\'], [',', ';', ' ', ' ', '\\'], $m[3])];
        }
        if (empty($f['SUMMARY']) || empty($f['DTSTART'])) continue;
        $sp = f1imp_split_summary($f['SUMMARY']['val']);
        if (!$sp) continue;
        $dt = f1imp_ics_dt($f['DTSTART']);
        if (!$dt) continue;
        $gp = f1imp_clean_gp($sp[0]);
        if ($gp === '') continue;
        $key = $sp[1];
        $ts = $dt->getTimestamp();

        // cari kelompok GP yang sama dan masih satu akhir pekan (jarak maksimal 7 hari)
        $gi = null;
        foreach ($groups as $idx => $g) {
            if (f1imp_same_gp($g['grand_prix'], $gp) && abs($g['ref'] - $ts) <= 7 * 86400) { $gi = $idx; break; }
        }
        if ($gi === null) {
            $groups[] = ['grand_prix' => $gp, 'circuit' => '', 'country' => '', 'ref' => $ts, 'sessions' => []];
            $gi = count($groups) - 1;
        }
        if (!isset($groups[$gi]['sessions'][$key])) $groups[$gi]['sessions'][$key] = $dt;
        if ($groups[$gi]['circuit'] === '' && !empty($f['LOCATION']['val'])) {
            $loc = array_values(array_filter(array_map('trim', explode(',', $f['LOCATION']['val'])), 'strlen'));
            if ($loc) {
                $groups[$gi]['circuit'] = $loc[0];
                if (count($loc) >= 2) $groups[$gi]['country'] = end($loc);
            }
        }
    }
    $out = [];
    foreach ($groups as $g) {
        if (empty($g['sessions']['race'])) continue; // akhir pekan tanpa balapan utama dilewati
        $sess = [];
        foreach (array_keys(F1IMP_SESSIONS) as $k) $sess[$k] = $g['sessions'][$k] ?? null;
        $out[] = ['grand_prix' => $g['grand_prix'], 'circuit' => $g['circuit'], 'country' => f1imp_country_from_gp($g['grand_prix']) ?: $g['country'], 'is_sprint' => !empty($sess['sprint']) || !empty($sess['sprint_quali']), 'sessions' => $sess];
    }
    if (!$out) throw new RuntimeException('Tidak ada balapan yang terbaca di file .ics. Judul event harus seperti "Australian Grand Prix - Race" atau "Practice 1 (Australian Grand Prix)".');
    return $out;
}

// Unduh file kalender dari link (https:// atau webcal://) ke file sementara. Mengembalikan path file sementara.
function f1imp_fetch_url(string $url): string {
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

    $tmp = tempnam(sys_get_temp_dir(), 'f1ics');
    if ($tmp === false || file_put_contents($tmp, $body) === false) throw new RuntimeException('Gagal menyimpan file sementara.');
    return $tmp;
}

// Apakah balapan ini sudah ada di database? Sama kalau jamnya satu akhir pekan (selisih <= 2 hari),
// atau namanya sama dan jaraknya <= 20 hari (supaya musim lain tidak dianggap sama)
function f1imp_find_existing(array $existing, string $gp, int $ts): bool {
    foreach ($existing as $e) {
        $et = strtotime((string) $e['race_time']);
        if (!$et) continue;
        $d = abs($et - $ts);
        if ($d <= 2 * 86400) return true;
        if ($d <= 20 * 86400 && f1imp_same_gp((string) $e['grand_prix'], $gp)) return true;
    }
    return false;
}

/* ---- alur ---- */

function f1imp_fmt(?string $v): ?string {
    $v = trim((string) $v);
    if ($v === '') return null;
    $t = strtotime(str_replace('T', ' ', $v));
    return $t ? date('Y-m-d H:i:s', $t) : null;
}
function f1imp_val(?string $v): string {
    return $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
}

$error = '';
$notice = '';
$preview = null;
$skipped = 0;

// Langkah 2: simpan balapan yang dicentang (isi form pratinjau, sudah bisa diedit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    $existing = $pdo->query("SELECT id, grand_prix, race_time FROM f1_races")->fetchAll();
    $ins = $pdo->prepare("INSERT INTO f1_races (grand_prix, country, circuit, is_sprint, fp1_time, fp2_time, fp3_time, sprint_quali_time, sprint_time, quali_time, race_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $added = 0; $dupe = 0; $bad = 0;
    $statusVal = 'scheduled'; // enum status di tabel: scheduled / finished / cancelled
    try {
        $pdo->beginTransaction();
        foreach ((array) ($_POST['r'] ?? []) as $r) {
            if (empty($r['save'])) continue;
            $gp = trim((string) ($r['grand_prix'] ?? ''));
            $race = f1imp_fmt($r['race_time'] ?? '');
            if ($gp === '' || !$race) { $bad++; continue; }
            if (f1imp_find_existing($existing, $gp, strtotime($race))) { $dupe++; continue; }
            $sprint = !empty($r['is_sprint']);
            $ins->execute([
                $gp, trim((string) ($r['country'] ?? '')), trim((string) ($r['circuit'] ?? '')), $sprint ? 1 : 0,
                f1imp_fmt($r['fp1_time'] ?? ''),
                $sprint ? null : f1imp_fmt($r['fp2_time'] ?? ''),
                $sprint ? null : f1imp_fmt($r['fp3_time'] ?? ''),
                $sprint ? f1imp_fmt($r['sprint_quali_time'] ?? '') : null,
                $sprint ? f1imp_fmt($r['sprint_time'] ?? '') : null,
                f1imp_fmt($r['quali_time'] ?? ''), $race, $statusVal,
            ]);
            $existing[] = ['id' => 0, 'grand_prix' => $gp, 'race_time' => $race];
            $added++;
        }
        $pdo->commit();
        $notice = "$added balapan disimpan.";
        if ($dupe) $notice .= " $dupe dilewati (sudah ada).";
        if ($bad) $notice .= " $bad dilewati (nama atau jam Race kosong).";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'Gagal menyimpan: ' . $e->getMessage();
    }
}

// Langkah 1: baca file / link -> pratinjau
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview'])) {
    try {
        $link = trim((string) ($_POST['ics_url'] ?? ''));
        $hasFile = !empty($_FILES['file']['tmp_name']) && $_FILES['file']['error'] === UPLOAD_ERR_OK;
        if (!$hasFile && $link === '') throw new RuntimeException('Pilih file atau tempel link kalender dulu.');
        $tz = new DateTimeZone('Asia/Jakarta'); // dipakai untuk CSV/Excel; .ics sudah membawa zona waktunya

        if ($hasFile) {
            if ($_FILES['file']['size'] > 2 * 1024 * 1024) throw new RuntimeException('File terlalu besar (maksimal 2 MB).');
            $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
            if ($ext === 'ics') $raw = f1imp_read_ics($_FILES['file']['tmp_name']);
            elseif ($ext === 'xlsx') $raw = f1imp_table_to_races(f1imp_read_xlsx($_FILES['file']['tmp_name']), $tz);
            elseif (in_array($ext, ['csv', 'txt'], true)) $raw = f1imp_table_to_races(f1imp_read_csv($_FILES['file']['tmp_name']), $tz);
            else throw new RuntimeException('Format belum didukung. Pakai file .ics.');
        } else {
            $tmpIcs = f1imp_fetch_url($link);
            try { $raw = f1imp_read_ics($tmpIcs); } finally { @unlink($tmpIcs); }
        }

        $jkt = new DateTimeZone('Asia/Jakarta');
        $existing = $pdo->query("SELECT id, grand_prix, race_time FROM f1_races")->fetchAll();
        $now = time();
        $onlyFuture = !empty($_POST['only_future']);

        $preview = [];
        foreach ($raw as $r) {
            $times = [];
            foreach (array_keys(F1IMP_SESSIONS) as $k) {
                $dt = $r['sessions'][$k] ?? null;
                if ($dt) { $dt->setTimezone($jkt); $times[$k] = $dt->format('Y-m-d H:i:s'); }
                else $times[$k] = null;
            }
            $isSprint = !empty($r['is_sprint']) || $times['sprint'] !== null || $times['sprint_quali'] !== null;
            if ($isSprint) { $times['fp2'] = null; $times['fp3'] = null; }
            else { $times['sprint_quali'] = null; $times['sprint'] = null; }
            $ts = strtotime($times['race']);
            $status = 'baru';
            if ($onlyFuture && $ts < $now - 3 * 3600) $status = 'lewat';
            elseif (f1imp_find_existing($existing, $r['grand_prix'], $ts)) $status = 'ada';
            foreach ($preview as $p) {
                if ($p['status'] === 'baru' && $status === 'baru' && f1imp_same_gp($p['grand_prix'], $r['grand_prix']) && abs(strtotime($p['times']['race']) - $ts) <= 20 * 86400) { $status = 'ada'; break; }
            }
            $preview[] = [
                'grand_prix' => $r['grand_prix'],
                'country'    => $r['country'] !== '' ? $r['country'] : f1imp_country_from_gp($r['grand_prix']),
                'circuit'    => $r['circuit'],
                'is_sprint'  => $isSprint,
                'times'      => $times,
                'status'     => $status,
            ];
        }
        usort($preview, fn($a, $b) => strcmp($a['times']['race'], $b['times']['race']));
        if (!$preview) throw new RuntimeException('Tidak ada balapan yang terbaca dari file itu.');
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $preview = null;
    }
}

require_once 'includes/header.php';
require_once 'includes/wp.php';

$labels = ['baru' => 'Baru', 'ada' => 'Sudah ada', 'lewat' => 'Sudah lewat'];
$nBaru = 0;
if ($preview) foreach ($preview as $p) if ($p['status'] === 'baru') $nBaru++;
?>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Import Kalender F1</h1>
        <a href="f1.php#kalender" class="wpa-btn wpa-btn--sm">Kembali</a>
    </div>

    <?php if ($notice): ?><p class="wpa-muted" style="margin:0 0 12px;"><strong><?= htmlspecialchars($notice) ?></strong> <a href="f1.php#kalender">Lihat kalender</a></p><?php endif; ?>
    <?php if ($error): ?><p style="margin:0 0 12px;color:#b00020;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

<?php if (!$preview): ?>

    <form method="post" enctype="multipart/form-data" class="wpa-narrow">
        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Kalender F1</h2></div>
            <div class="wpa-box__body">
                <div class="wpa-field">
                    <label class="wpa-label" for="file">File kalender (.ics)</label>
                    <input type="file" name="file" id="file" accept=".ics,.csv,.xlsx,.txt" class="wpa-input">
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="ics_url">Atau link kalender</label>
                    <input type="text" name="ics_url" id="ics_url" inputmode="url" autocapitalize="off" autocomplete="off" class="wpa-input" placeholder="https://.../kalender-f1.ics">
                </div>
                <label class="wpa-check">
                    <input type="checkbox" name="only_future" value="1" checked>
                    <span><strong>Lewati yang sudah lewat</strong></span>
                </label>
                <p class="wpa-muted wpa-small" style="margin:0;">Belum ada yang tersimpan sebelum kamu klik Simpan.</p>
            </div>
        </div>
        <div class="wpa-formbar">
            <a href="f1.php#kalender" class="wpa-btn">Batal</a>
            <button type="submit" name="preview" value="1" class="wpa-btn wpa-btn--primary">Lihat Pratinjau</button>
        </div>
    </form>

<?php else: ?>

    <form method="post" class="wpa-narrow">
        <p class="wpa-muted wpa-small" style="margin:0 0 12px;"><?= $nBaru ?> balapan baru. Yang dicentang akan disimpan, isinya masih bisa diedit.</p>

        <?php foreach ($preview as $i => $p): $t = $p['times']; $n = "r[$i]"; ?>
        <div class="wpa-box f1i"<?= $p['status'] !== 'baru' ? ' style="opacity:.6;"' : '' ?>>
            <div class="wpa-box__head"><h2 class="wpa-h2"><?= htmlspecialchars($p['grand_prix']) ?> <span class="wpa-badge<?= $p['status'] === 'baru' ? ' wpa-badge--today' : ($p['status'] === 'lewat' ? ' wpa-badge--done' : '') ?>"><?= $labels[$p['status']] ?></span></h2></div>
            <div class="wpa-box__body">

                <label class="wpa-check">
                    <input type="checkbox" name="<?= $n ?>[save]" value="1" <?= $p['status'] === 'baru' ? 'checked' : '' ?>>
                    <span><strong>Simpan weekend ini</strong></span>
                </label>

                <div class="wpa-field">
                    <label class="wpa-label">Nama Grand Prix</label>
                    <input type="text" name="<?= $n ?>[grand_prix]" value="<?= htmlspecialchars($p['grand_prix']) ?>" class="wpa-input wpa-input--big">
                </div>

                <div class="wpa-row">
                    <div class="wpa-field">
                        <label class="wpa-label">Negara / Tuan Rumah</label>
                        <input type="text" name="<?= $n ?>[country]" value="<?= htmlspecialchars($p['country']) ?>" class="wpa-input">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label">Nama Sirkuit</label>
                        <input type="text" name="<?= $n ?>[circuit]" value="<?= htmlspecialchars($p['circuit']) ?>" class="wpa-input">
                    </div>
                </div>

                <label class="wpa-check">
                    <input type="checkbox" name="<?= $n ?>[is_sprint]" value="1" class="f1i-sprint" <?= $p['is_sprint'] ? 'checked' : '' ?>>
                    <span><strong>Sprint Weekend</strong><small>Tanpa FP2 &amp; FP3</small></span>
                </label>

                <div class="wpa-field">
                    <label class="wpa-label">Free Practice 1 (FP1)</label>
                    <input type="datetime-local" name="<?= $n ?>[fp1_time]" value="<?= f1imp_val($t['fp1']) ?>" class="wpa-input">
                </div>

                <div class="f1i-normal">
                    <div class="wpa-field">
                        <label class="wpa-label">Free Practice 2 (FP2)</label>
                        <input type="datetime-local" name="<?= $n ?>[fp2_time]" value="<?= f1imp_val($t['fp2']) ?>" class="wpa-input">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label">Free Practice 3 (FP3)</label>
                        <input type="datetime-local" name="<?= $n ?>[fp3_time]" value="<?= f1imp_val($t['fp3']) ?>" class="wpa-input">
                    </div>
                </div>

                <div class="f1i-sprintbox">
                    <div class="wpa-field">
                        <label class="wpa-label">Sprint Qualifying</label>
                        <input type="datetime-local" name="<?= $n ?>[sprint_quali_time]" value="<?= f1imp_val($t['sprint_quali']) ?>" class="wpa-input">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label">Sprint Race</label>
                        <input type="datetime-local" name="<?= $n ?>[sprint_time]" value="<?= f1imp_val($t['sprint']) ?>" class="wpa-input">
                    </div>
                </div>

                <div class="wpa-field">
                    <label class="wpa-label">Qualifying (Q1-Q3)</label>
                    <input type="datetime-local" name="<?= $n ?>[quali_time]" value="<?= f1imp_val($t['quali']) ?>" class="wpa-input">
                </div>

                <div class="wpa-field">
                    <label class="wpa-label wpa-label--accent">Main Race (Minggu)</label>
                    <input type="datetime-local" name="<?= $n ?>[race_time]" value="<?= f1imp_val($t['race']) ?>" class="wpa-input">
                </div>

            </div>
        </div>
        <?php endforeach; ?>

        <div class="wpa-formbar">
            <a href="f1-import.php" class="wpa-btn">Batal</a>
            <button type="submit" name="confirm" value="1" class="wpa-btn wpa-btn--primary">Simpan Weekend</button>
        </div>
    </form>

    <script>
    (function () {
        document.querySelectorAll('.f1i').forEach(function (box) {
            var toggle = box.querySelector('.f1i-sprint');
            var normal = box.querySelector('.f1i-normal');
            var sprint = box.querySelector('.f1i-sprintbox');
            function apply() {
                var s = toggle.checked;
                normal.style.display = s ? 'none' : '';
                sprint.style.display = s ? '' : 'none';
                normal.querySelectorAll('input').forEach(function (i) { i.disabled = s; });
                sprint.querySelectorAll('input').forEach(function (i) { i.disabled = !s; });
            }
            toggle.addEventListener('change', apply);
            apply();
        });
    })();
    </script>

<?php endif; ?>

</div>

<?php require_once 'includes/footer.php'; ?>