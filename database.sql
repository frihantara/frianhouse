-- ============================================================================
-- Frihantara — struktur database + DATA CONTOH (dummy)
-- Import lewat phpMyAdmin (tab Import) ke database kosong, mis. `frihantara`.
-- Semua isi di bawah ini contoh saja dan bisa diedit / dihapus lewat halaman admin.
--
-- Login admin contoh:  username = admin   password = admin123
-- (Langsung ganti di Admin > Ganti Username / Password setelah login.)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ---------------------------------------------------------------------------
-- Akun admin & pembatas percobaan login
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO users (id, username, password) VALUES
(1, 'admin', '$2y$10$5jrgKE33h.r6rsVFx3Il2eJKGBx/PRxVw9ZZOWvYFGeHY4FAIFuTi');

CREATE TABLE IF NOT EXISTS login_attempts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(64) NOT NULL,
    username VARCHAR(60) NOT NULL DEFAULT '',
    attempted_at INT UNSIGNED NOT NULL,
    KEY idx_ip (ip), KEY idx_user (username), KEY idx_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Author & artikel (berita)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS authors (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(140) NOT NULL,
    tagline VARCHAR(160) NULL,
    bio TEXT NULL,
    avatar VARCHAR(500) NULL,
    social_url VARCHAR(500) NULL,
    verified TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NULL,
    UNIQUE KEY uniq_author_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO authors (id, name, slug, tagline, bio, avatar, social_url, verified, created_at) VALUES
(1, 'Penulis Demo', 'penulis-demo', 'Menulis tentang bola, balapan, dan hal-hal kecil.', 'Ini profil contoh. Ubah nama, foto, dan bio lewat Admin > Author.', NULL, NULL, 1, '2026-12-01 09:00:00');

CREATE TABLE IF NOT EXISTS author_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    author_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    created_at DATETIME NULL,
    UNIQUE KEY uniq_author_cat (author_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO author_categories (author_id, name, created_at) VALUES
(1, 'Sepak Bola', '2026-12-01 09:00:00'),
(1, 'Formula 1', '2026-12-01 09:00:00'),
(1, 'Film', '2026-12-01 09:00:00'),
(1, 'Musik', '2026-12-01 09:00:00'),
(1, 'Catatan', '2026-12-01 09:00:00');

CREATE TABLE IF NOT EXISTS posts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL UNIQUE,
    excerpt TEXT NULL,
    content LONGTEXT NULL,
    featured_image VARCHAR(1000) NULL DEFAULT NULL,
    category VARCHAR(100) NULL,
    author VARCHAR(120) NULL,
    author_id INT UNSIGNED NULL,
    status ENUM('draft','published') NOT NULL DEFAULT 'draft',
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    seo_title VARCHAR(160) NULL,
    tags VARCHAR(500) NULL,
    published_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_status (status), KEY idx_category (category), KEY idx_author (author_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO posts (title, slug, excerpt, content, featured_image, category, author, author_id, status, is_featured, seo_title, tags, published_at, created_at) VALUES
('Contoh Berita: Tim Kota Pesisir Menang Tipis di Laga Pembuka', 'contoh-berita-tim-kota-pesisir-menang-tipis',
 'Ini artikel contoh. Tim fiktif Kota Pesisir menang 2-1 lewat gol telat di menit akhir.',
 '<p>Ini artikel contoh untuk menunjukkan tampilan halaman berita. Semua nama tim dan pemain di sini fiktif.</p><h2>Jalannya pertandingan</h2><p>Tim Kota Pesisir tertinggal lebih dulu, lalu menyamakan kedudukan sebelum turun minum. Gol kemenangan datang di menit-menit akhir lewat sundulan bek tengah.</p><p>Edit atau hapus artikel ini lewat <b>Admin &gt; Artikel</b>.</p>',
 'https://picsum.photos/seed/frihantara-bola/1200/630', 'Sepak Bola', 'Penulis Demo', 1, 'published', 1,
 'Tim Kota Pesisir Menang Tipis di Laga Pembuka', 'sepak bola, contoh, laga pembuka', '2026-12-08 19:00:00', '2026-12-08 19:00:00'),
('Contoh Berita: Strategi Pit Stop yang Mengubah Hasil Balapan', 'contoh-berita-strategi-pit-stop',
 'Artikel contoh tentang bagaimana satu keputusan pit stop bisa membalik urutan finis.',
 '<p>Artikel contoh. Di balapan fiktif ini, tim yang masuk pit lebih awal berhasil melompati dua mobil di depannya.</p><h2>Undercut dan overcut</h2><p>Undercut berarti masuk pit lebih dulu untuk memanfaatkan ban baru. Overcut sebaliknya: bertahan di lintasan saat lawan masuk pit.</p>',
 'https://picsum.photos/seed/frihantara-f1/1200/630', 'Formula 1', 'Penulis Demo', 1, 'published', 0,
 'Strategi Pit Stop yang Mengubah Hasil Balapan', 'formula 1, pit stop, strategi', '2026-12-07 20:00:00', '2026-12-07 20:00:00'),
('Contoh Ulasan: Film Fiktif yang Cocok Ditonton Akhir Pekan', 'contoh-ulasan-film-akhir-pekan',
 'Ulasan contoh untuk sebuah film fiktif bertema petualangan keluarga.',
 '<p>Ini ulasan contoh. Film fiktif <i>Langit di Atas Dermaga</i> bercerita tentang dua saudara yang memperbaiki perahu peninggalan kakek mereka.</p><p>Ceritanya ringan, visualnya hangat, cocok ditonton bareng keluarga.</p>',
 'https://picsum.photos/seed/frihantara-film/1200/630', 'Film', 'Penulis Demo', 1, 'published', 0,
 'Ulasan Film Fiktif untuk Akhir Pekan', 'film, ulasan, contoh', '2026-12-05 10:00:00', '2026-12-05 10:00:00'),
('Contoh Catatan: Playlist untuk Menemani Kerja Pagi', 'contoh-catatan-playlist-kerja-pagi',
 'Catatan contoh berisi daftar lagu fiktif untuk menemani kerja di pagi hari.',
 '<p>Catatan contoh. Berikut beberapa lagu fiktif yang enak didengar sambil kerja:</p><ul><li>Pagi di Stasiun — Band Contoh</li><li>Kopi Kedua — Penyanyi Contoh</li><li>Jalan Pulang — Duo Contoh</li></ul>',
 'https://picsum.photos/seed/frihantara-musik/1200/630', 'Musik', 'Penulis Demo', 1, 'published', 0,
 'Playlist Contoh untuk Kerja Pagi', 'musik, playlist, contoh', '2026-12-03 07:30:00', '2026-12-03 07:30:00'),
('Contoh Catatan: Belajar Bikin Website Sendiri', 'contoh-catatan-belajar-bikin-website',
 'Catatan contoh tentang belajar membuat website pribadi dengan PHP dan MySQL.',
 '<p>Catatan contoh. Website ini dibuat dengan PHP native dan MySQL, tanpa framework berat.</p><blockquote>Mulai dari yang kecil, rapikan pelan-pelan.</blockquote>',
 'https://picsum.photos/seed/frihantara-catatan/1200/630', 'Catatan', 'Penulis Demo', 1, 'published', 0,
 'Belajar Bikin Website Sendiri', 'catatan, website, php', '2026-12-01 21:00:00', '2026-12-01 21:00:00'),
('Draf Contoh (belum terbit)', 'draf-contoh-belum-terbit',
 'Artikel contoh berstatus draf, hanya terlihat di admin.',
 '<p>Ini draf contoh. Ubah status ke Terbit di halaman edit untuk menampilkannya.</p>',
 NULL, 'Catatan', 'Penulis Demo', 1, 'draft', 0, NULL, NULL, NULL, '2026-12-09 12:00:00');

CREATE TABLE IF NOT EXISTS comments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    parent_id INT UNSIGNED NULL DEFAULT NULL,
    nama VARCHAR(80) NOT NULL,
    is_admin TINYINT(1) NOT NULL DEFAULT 0,
    avatar VARCHAR(500) NULL,
    isi TEXT NOT NULL,
    ip_hash VARCHAR(64) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    KEY idx_post (post_id), KEY idx_parent (parent_id), KEY idx_ip (ip_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO comments (id, post_id, parent_id, nama, is_admin, avatar, isi, ip_hash, created_at) VALUES
(1, 1, NULL, 'Pembaca Contoh', 0, NULL, 'Komentar contoh. Seru banget laganya!', '', '2026-12-08 21:00:00'),
(2, 1, 1, 'Penulis Demo', 1, NULL, 'Balasan contoh dari admin. Terima kasih sudah mampir!', '', '2026-12-08 21:30:00');

-- Statistik kunjungan & share (diisi otomatis oleh track.php)
CREATE TABLE IF NOT EXISTS post_views (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    visitor CHAR(16) NOT NULL,
    referrer VARCHAR(60) NULL,
    device VARCHAR(20) NULL,
    viewed_at DATETIME NOT NULL,
    KEY idx_post (post_id), KEY idx_time (viewed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS post_shares (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    platform VARCHAR(30) NOT NULL,
    visitor CHAR(16) NOT NULL,
    shared_at DATETIME NOT NULL,
    KEY idx_post (post_id), KEY idx_time (shared_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pesan dari halaman Kontak (dibaca di Dashboard admin)
CREATE TABLE IF NOT EXISTS contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    email VARCHAR(120) NOT NULL,
    message TEXT NOT NULL,
    ip_hash CHAR(64) NOT NULL DEFAULT '',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Galeri
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS gallery (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    image_path VARCHAR(1000) NOT NULL,
    source_type ENUM('link','upload') NOT NULL DEFAULT 'link',
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO gallery (title, image_path, source_type, created_at) VALUES
('Foto Contoh 1', 'https://picsum.photos/seed/galeri-1/1200/800', 'link', '2026-12-01 08:00:00'),
('Foto Contoh 2', 'https://picsum.photos/seed/galeri-2/800/1200', 'link', '2026-12-02 08:00:00'),
('Foto Contoh 3', 'https://picsum.photos/seed/galeri-3/1200/900', 'link', '2026-12-03 08:00:00'),
('Foto Contoh 4', 'https://picsum.photos/seed/galeri-4/1000/1000', 'link', '2026-12-04 08:00:00');

-- ---------------------------------------------------------------------------
-- Film, series & aktor favorit (semua fiktif, edit di Admin > Film)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS film_favorites (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    type ENUM('film','series','actor') NOT NULL DEFAULT 'film',
    title VARCHAR(200) NOT NULL,
    image_url VARCHAR(500) NULL,
    imdb_url VARCHAR(500) NULL,
    rank_no INT NOT NULL DEFAULT 0,
    note VARCHAR(255) NULL,
    rating DECIMAL(3,1) NULL,
    description TEXT NULL,
    cast_list TEXT NULL,
    country VARCHAR(100) NULL,
    KEY idx_type_rank (type, rank_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO film_favorites (type, title, image_url, imdb_url, rank_no, note, rating, description, cast_list, country) VALUES
('film', 'Langit di Atas Dermaga', 'https://placehold.co/500x750/111111/ffffff?text=Langit+di+Atas+Dermaga', NULL, 1, '2024 · Keluarga', 8.4, 'Film contoh. Dua saudara memperbaiki perahu peninggalan kakek mereka sebelum musim badai tiba.', 'Raka Pratama, Sari Wulandari', 'Indonesia'),
('film', 'Jalan Pulang Terakhir', 'https://placehold.co/500x750/ff3300/ffffff?text=Jalan+Pulang+Terakhir', NULL, 2, '2023 · Drama', 7.9, 'Film contoh. Seorang sopir bus malam mengantar penumpang terakhirnya pulang di malam tahun baru.', 'Bima Santoso, Sari Wulandari', 'Indonesia'),
('film', 'Kode Senja', 'https://placehold.co/500x750/1d4ed8/ffffff?text=Kode+Senja', NULL, 3, '2025 · Thriller', 7.5, 'Film contoh. Programmer muda menemukan pesan rahasia di dalam aplikasi lama kantornya.', 'Raka Pratama, Dimas Aditya', 'Indonesia'),
('film', 'Pasar Malam', 'https://placehold.co/500x750/16a34a/ffffff?text=Pasar+Malam', NULL, 4, '2022 · Komedi', 7.1, 'Film contoh. Kekacauan kecil di pasar malam kampung yang berakhir hangat.', 'Dimas Aditya', 'Indonesia'),
('series', 'Kantor Lantai Tujuh', 'https://placehold.co/500x750/7c3aed/ffffff?text=Kantor+Lantai+Tujuh', NULL, 1, '2 musim · Komedi', 8.2, 'Series contoh. Keseharian karyawan sebuah agensi kecil yang selalu dikejar tenggat.', 'Sari Wulandari, Bima Santoso', 'Indonesia'),
('series', 'Detektif Pesisir', 'https://placehold.co/500x750/0f766e/ffffff?text=Detektif+Pesisir', NULL, 2, '1 musim · Misteri', 7.8, 'Series contoh. Detektif kota kecil memecahkan kasus-kasus aneh di sepanjang pantai utara.', 'Raka Pratama', 'Indonesia'),
('actor', 'Raka Pratama', 'https://placehold.co/500x500/111111/ffffff?text=Raka+Pratama', NULL, 0, 'Aktor contoh', NULL, 'Aktor fiktif untuk data contoh. Edit atau hapus di Admin > Film > Aktor.', NULL, 'Indonesia'),
('actor', 'Sari Wulandari', 'https://placehold.co/500x500/ff3300/ffffff?text=Sari+Wulandari', NULL, 0, 'Aktris contoh', NULL, 'Aktris fiktif untuk data contoh.', NULL, 'Indonesia');

-- ---------------------------------------------------------------------------
-- Musik favorit (semua fiktif, edit di Admin > Musik)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS music_favorites (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    type ENUM('song','album','artist') NOT NULL DEFAULT 'song',
    title VARCHAR(200) NOT NULL,
    artist VARCHAR(200) NULL,
    album VARCHAR(200) NULL,
    year VARCHAR(50) NULL,
    genre VARCHAR(150) NULL,
    country VARCHAR(100) NULL,
    image_url VARCHAR(500) NULL,
    apple_url VARCHAR(500) NULL,
    preview_url VARCHAR(500) NULL,
    note VARCHAR(255) NULL,
    description TEXT NULL,
    rank_no INT NOT NULL DEFAULT 0,
    KEY idx_type_rank (type, rank_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO music_favorites (type, title, artist, album, year, genre, country, image_url, apple_url, preview_url, note, description, rank_no) VALUES
('song', 'Pagi di Stasiun', 'Band Contoh', 'Rute Pulang', '2024', 'Indie Pop', NULL, 'https://placehold.co/600x600/111111/ffffff?text=Pagi+di+Stasiun', NULL, NULL, 'Lagu contoh', 'Lagu fiktif untuk data contoh.', 1),
('song', 'Kopi Kedua', 'Penyanyi Contoh', 'Meja Pojok', '2023', 'Akustik', NULL, 'https://placehold.co/600x600/ff3300/ffffff?text=Kopi+Kedua', NULL, NULL, 'Lagu contoh', 'Lagu fiktif untuk data contoh.', 2),
('song', 'Jalan Pulang', 'Duo Contoh', NULL, '2025', 'Pop', NULL, 'https://placehold.co/600x600/1d4ed8/ffffff?text=Jalan+Pulang', NULL, NULL, NULL, 'Lagu fiktif untuk data contoh.', 3),
('album', 'Rute Pulang', 'Band Contoh', NULL, '2024', 'Indie Pop', NULL, 'https://placehold.co/600x600/16a34a/ffffff?text=Rute+Pulang', NULL, NULL, 'Album contoh', 'Album fiktif berisi 9 lagu.', 1),
('artist', 'Band Contoh', NULL, NULL, '2018–sekarang', 'Indie Pop', 'Cirebon', 'https://placehold.co/600x600/7c3aed/ffffff?text=Band+Contoh', NULL, NULL, NULL, 'Band fiktif untuk data contoh.', 1);

-- ---------------------------------------------------------------------------
-- Sepak bola (klasemen diambil otomatis dari ESPN tanpa akun; jadwal diisi di admin)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS football_teams (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    league VARCHAR(120) NULL,
    color VARCHAR(20) NULL,
    description TEXT NULL,
    logo VARCHAR(500) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO football_teams (id, name, league, color, description) VALUES
(1, 'Real Madrid CF', 'La Liga', '#F5F5F5', 'Los Blancos. Klub dengan sejarah terhebat di dunia.'),
(2, 'Persib Bandung', 'Liga 1 Indonesia', '#003366', 'Pangeran Biru. Kebanggaan tanah Pasundan.');

CREATE TABLE IF NOT EXISTS football_matches (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    home_team VARCHAR(120) NOT NULL,
    away_team VARCHAR(120) NOT NULL,
    competition VARCHAR(120) NULL,
    match_date DATETIME NOT NULL,
    match_time TIME NULL DEFAULT '00:00:00',
    venue VARCHAR(160) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
    KEY idx_date (match_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO football_matches (home_team, away_team, competition, match_date, venue, status) VALUES
('Persib Bandung', 'Tim Contoh FC', 'Liga 1 Indonesia', '2027-01-10 19:00:00', 'Stadion Contoh', 'scheduled'),
('Real Madrid CF', 'Club Contoh', 'La Liga', '2027-01-12 03:00:00', 'Santiago Bernabéu', 'scheduled'),
('Tim Contoh FC', 'Persib Bandung', 'Liga 1 Indonesia', '2027-01-24 15:30:00', 'Stadion Contoh 2', 'scheduled');

-- ---------------------------------------------------------------------------
-- Formula 1 (klasemen diambil otomatis dari Jolpica/OpenF1 tanpa akun; jadwal diisi di admin)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS f1_drivers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    number INT NULL,
    team VARCHAR(120) NULL,
    nationality VARCHAR(80) NULL,
    photo VARCHAR(500) NULL,
    bio TEXT NULL,
    color VARCHAR(7) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO f1_drivers (id, name, number, team, nationality, bio) VALUES
(1, 'Max Verstappen', 1, 'Red Bull Racing', 'Dutch', 'Juara Dunia bertahan yang dominan di era modern.'),
(2, 'Lewis Hamilton', 44, 'Scuderia Ferrari', 'British', 'Pembalap F1 paling sukses secara statistik, kini berseragam merah.');

CREATE TABLE IF NOT EXISTS f1_races (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    grand_prix VARCHAR(120) NOT NULL,
    country VARCHAR(80) NULL,
    circuit VARCHAR(160) NULL,
    is_sprint TINYINT(1) NOT NULL DEFAULT 0,
    fp1_time DATETIME NULL,
    fp2_time DATETIME NULL,
    fp3_time DATETIME NULL,
    sprint_quali_time DATETIME NULL,
    sprint_time DATETIME NULL,
    quali_time DATETIME NULL,
    race_time DATETIME NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'upcoming',
    KEY idx_race (race_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO f1_races (grand_prix, country, circuit, is_sprint, fp1_time, fp2_time, fp3_time, sprint_quali_time, sprint_time, quali_time, race_time, status) VALUES
('Grand Prix Contoh Pertama', 'Australia', 'Sirkuit Contoh A', 0, '2027-03-12 08:30:00', '2027-03-12 12:00:00', '2027-03-13 08:30:00', NULL, NULL, '2027-03-13 12:00:00', '2027-03-14 11:00:00', 'upcoming'),
('Grand Prix Contoh Sprint', 'China', 'Sirkuit Contoh B', 1, '2027-03-26 10:30:00', NULL, NULL, '2027-03-26 14:30:00', '2027-03-27 10:00:00', '2027-03-27 14:00:00', '2027-03-28 14:00:00', 'upcoming'),
('Grand Prix Contoh Malam', 'Bahrain', 'Sirkuit Contoh C', 0, '2027-04-09 18:30:00', '2027-04-09 22:00:00', '2027-04-10 19:30:00', NULL, NULL, '2027-04-10 23:00:00', '2027-04-11 22:00:00', 'upcoming');
