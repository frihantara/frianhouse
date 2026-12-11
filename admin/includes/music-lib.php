<?php
// Helper halaman Musik (admin). Semua data diisi manual di admin, tanpa API luar.

function mu_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function mu_url_ok($u) { return $u === '' || (bool)preg_match('~^https?://~i', $u); }
function mu_norm($s) { return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string)$s))); }
