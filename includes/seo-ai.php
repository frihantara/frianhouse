<?php
// includes/seo-ai.php
// SEO otomatis TANPA AI / API: judul SEO, ringkasan, dan tag diisi dari judul, kategori & isi artikel.
// Plus migrasi kolom DB otomatis. Dipakai oleh: admin/post-create.php, admin/post-edit.php, blog/read.php

// ---------------------------------------------------------------------------
// DATABASE: tambah kolom seo_title & tags otomatis kalau belum ada (tidak perlu buka phpMyAdmin)
// Mengembalikan ['seo_title' => bool, 'tags' => bool] = kolom mana yang tersedia.
// ---------------------------------------------------------------------------
function seo_ai_schema(PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = ['seo_title' => false, 'tags' => false];
    try {
        $have = [];
        foreach ($pdo->query('SHOW COLUMNS FROM posts') as $r) $have[strtolower($r['Field'])] = true;
        if (empty($have['seo_title'])) {
            try { $pdo->exec('ALTER TABLE posts ADD COLUMN seo_title VARCHAR(160) NULL'); $have['seo_title'] = true; }
            catch (Throwable $e) { error_log('seo-ai: gagal tambah kolom seo_title: ' . $e->getMessage()); }
        }
        if (empty($have['tags'])) {
            try { $pdo->exec('ALTER TABLE posts ADD COLUMN tags VARCHAR(500) NULL'); $have['tags'] = true; }
            catch (Throwable $e) { error_log('seo-ai: gagal tambah kolom tags: ' . $e->getMessage()); }
        }
        $cache['seo_title'] = !empty($have['seo_title']);
        $cache['tags']      = !empty($have['tags']);
    } catch (Throwable $e) {
        error_log('seo-ai: ' . $e->getMessage());
    }
    return $cache;
}

// ---------------------------------------------------------------------------
// HELPER TEKS
// ---------------------------------------------------------------------------
function seo_ai_plain(string $html, int $max = 6000): string {
    $html = preg_replace('#<(script|style|table)\b[^>]*>.*?</\1>#is', ' ', $html);
    $html = preg_replace('#</(p|div|h[1-6]|li|blockquote|br)>#i', ' $0', $html);
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = trim((string)preg_replace('/\s+/u', ' ', $t));
    return mb_substr($t, 0, $max);
}

// Potong rapi: berhenti di akhir kalimat, kalau tidak ada berhenti di batas kata (tanpa "...")
function seo_ai_trim(string $s, int $max): string {
    $s = trim((string)preg_replace('/\s+/u', ' ', $s));
    if (mb_strlen($s) <= $max) return $s;
    $cut = mb_substr($s, 0, $max);
    if (preg_match('/^(.*[.!?])(\s|$)/us', $cut, $m) && mb_strlen($m[1]) >= $max * 0.6) return trim($m[1]);
    $cut = preg_replace('/\s+\S*$/u', '', $cut);
    return rtrim((string)$cut, " ,;:-–—");
}

// "Foo, #Bar baz,foo" -> ['foo', 'bar baz']  (huruf kecil, unik, maks 8, maks 40 karakter/tag)
function seo_ai_tags_array($input): array {
    if (is_string($input)) $input = preg_split('/[,\n;]+/u', $input);
    if (!is_array($input)) return [];
    $out = [];
    foreach ($input as $t) {
        $t = mb_strtolower(trim((string)$t));
        $t = preg_replace('/[^\p{L}\p{N}\s\-\.\+]/u', '', ltrim($t, "#"));
        $t = trim((string)preg_replace('/\s+/u', ' ', (string)$t));
        if ($t === '' || mb_strlen($t) > 40) continue;
        $out[$t] = true;
        if (count($out) >= 8) break;
    }
    return array_keys($out);
}
function seo_ai_tags_string($input): string {
    return mb_substr(implode(', ', seo_ai_tags_array($input)), 0, 500);
}

// ---------------------------------------------------------------------------
// PENGISI OTOMATIS (tanpa AI)
// ---------------------------------------------------------------------------
function seo_ai_fallback_tags(string $title, string $category): array {
    $stop = '/^(yang|dan|di|ke|dari|untuk|pada|dengan|atau|ini|itu|adalah|akan|dalam|sebagai|juga|karena|agar|lebih|telah|sudah|oleh|bagi|para|sebuah|saat|hingga|secara|tentang|dapat|bisa|menjadi|apa|kenapa|bagaimana|cara)$/iu';
    $tags = [];
    if ($category !== '') $tags[] = $category;
    foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title), -1, PREG_SPLIT_NO_EMPTY) as $w) {
        if (mb_strlen($w) > 3 && !preg_match($stop, $w)) $tags[] = $w;
    }
    return seo_ai_tags_array($tags);
}

// Dipanggil saat simpan artikel: isi hanya yang masih kosong. Return [excerpt, seo_title, tags_string]
function seo_ai_complete(string $title, string $content, string $category, string $excerpt, string $seo_title, string $tags): array {
    if ($excerpt === '')   $excerpt = function_exists('seo_describe') ? seo_describe($content, 160) : seo_ai_trim(seo_ai_plain($content, 400), 160);
    if ($seo_title === '') $seo_title = seo_ai_trim($title, 60);
    if ($tags === '')      $tags = seo_ai_tags_string(seo_ai_fallback_tags($title, $category));
    return [$excerpt, $seo_title, $tags];
}
