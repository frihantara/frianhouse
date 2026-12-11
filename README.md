# Frihantara Personal Website

Ini adalah _source code_ untuk website personal Iwa Frihantara. Dibangun menggunakan PHP Native murni, PDO MySQL, HTML5, Vanilla JavaScript, dan CSS dengan pendekatan desain editorial (tanpa framework frontend/backend yang berat).

## 🚀 Persyaratan Sistem (Requirements)

- Web Server (Apache/Nginx)
- PHP versi 7.4 atau lebih baru (Disarankan PHP 8.x)
- MySQL versi 5.7+ atau MariaDB
- Ekstensi PHP: `pdo`, `pdo_mysql`, `session`

---

## 💻 Panduan Local Development (XAMPP / Laragon)

### 1. Instalasi Lingkungan

Jika belum memiliki web server lokal, unduh dan instal [XAMPP](https://www.apachefriends.org/index.html) atau [Laragon](https://laragon.org/). (Laragon sangat disarankan untuk Windows karena lebih modern dan cepat).

### 2. Lokasi Folder Project

Pindahkan folder project `frihantara` ke dalam direktori _document root_ web server Anda:

- **XAMPP:** Letakkan di folder `C:\xampp\htdocs\frihantara`
- **Laragon:** Letakkan di folder `C:\laragon\www\frihantara`

### 3. Menjalankan Apache dan MySQL

- Buka panel kontrol XAMPP / Laragon.
- Klik tombol **Start** pada modul **Apache** dan **MySQL**.

### 4. Membuat Database

- Buka browser dan akses: `http://localhost/phpmyadmin`
- Klik menu **Databases** (Basis Data).
- Buat database baru dengan nama: `frihantara`. Collation biarkan _utf8mb4_general_ci_.

### 5. Import Database

- Klik database `frihantara` yang baru dibuat di panel sebelah kiri.
- Klik tab **Import** di menu atas.
- Klik tombol **Choose File** dan pilih file `database.sql` yang ada di root folder project ini.
- Scroll ke bawah dan klik tombol **Import** (atau Go).

### 6. Konfigurasi Koneksi

Buka file `config/database.php` dan pastikan kredensialnya sesuai:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root'); // Default XAMPP/Laragon biasanya 'root'
define('DB_PASS', '');     // Default XAMPP biasanya kosong (Laragon juga)
define('DB_NAME', 'frihantara');
```

### 7. Menjalankan Website

Buka web browser dan kunjungi:

- **Halaman Publik:** `http://localhost/frihantara/`
- **Admin Dashboard:** `http://localhost/frihantara/admin/`

### 8. Akun Admin Default

- **Username:** admin
- **Password:** admin123
  _(Akun contoh dari `database.sql`. Segera ubah di Admin > Ganti Username / Password setelah login.)_

### 9. Data Contoh & Tanpa API Key

- Semua isi awal (artikel, film, series, aktor, musik, galeri, jadwal bola & F1) adalah **data contoh fiktif** dari `database.sql`. Semuanya bisa diedit atau dihapus lewat admin.
- Website ini **tidak memakai AI dan tidak butuh API key apa pun**. Film, musik, dan artikel diisi manual di admin.
- Pesan dari halaman Kontak disimpan ke tabel `contact_messages` dan tampil di Dashboard admin.
- Yang masih mengambil data publik **tanpa akun/key**: klasemen sepak bola (ESPN), klasemen & data F1 (Jolpica/OpenF1), dan jadwal sholat (Aladhan). Kalau sumbernya tidak bisa diakses, halaman memakai cache terakhir.

---

## 🌍 Panduan Deployment ke Hosting (Production)

Setelah website selesai dikembangkan di komputer lokal, ikuti langkah ini untuk mengunggahnya ke internet (Shared Hosting / cPanel).

### Tahap 1: Persiapan Domain & Hosting

1. Beli layanan Web Hosting dan Domain (misal: Niagahoster, Hostinger, dll).
2. Login ke control panel hosting Anda (biasanya cPanel atau hPanel).

### Tahap 2: Setup Database di Hosting

1. Di cPanel, cari menu **MySQL Databases**.
2. Buat database baru (misal: `u123456_frihantara`).
3. Buat user database baru beserta password yang kuat (misal: `u123456_iwa`).
4. **Penting:** Tambahkan user tersebut ke database yang baru dibuat (Add User to Database) dan centang _All Privileges_.
5. Masuk ke menu **phpMyAdmin** di cPanel, pilih database `u123456_frihantara`, lalu pilih tab **Import** dan unggah file `database.sql` (atau file _export_ dari localhost Anda jika sudah ada kontennya).

### Tahap 3: Upload File

1. Buka menu **File Manager** di cPanel.
2. Masuk ke folder `public_html` (ini adalah root website Anda).
3. Jadikan seluruh folder project lokal Anda menjadi file `.zip`.
4. Upload file `.zip` tersebut ke dalam `public_html`.
5. _Extract_ file `.zip` tersebut. Pastikan file `index.php` dan folder-folder lainnya (admin, config, dll) berada langsung di dalam `public_html`, bukan di dalam subfolder.

### Tahap 4: Penyesuaian Konfigurasi

1. Edit file `config/database.php` yang ada di hosting. Sesuaikan dengan data yang dibuat di Tahap 2:

```php
define('DB_HOST', 'localhost'); // Biasanya tetap localhost
define('DB_USER', 'u123456_iwa');
define('DB_PASS', 'PasswordKuatAnda!');
define('DB_NAME', 'u123456_frihantara');
```

2. Pastikan versi PHP di hosting (menu **Select PHP Version**) minimal diset ke PHP 7.4 atau PHP 8.x.

### Tahap 5: Keamanan & HTTPS

1. Aktifkan SSL (biasanya Let's Encrypt secara gratis) di menu **SSL/TLS Status** agar website dapat diakses via HTTPS.
2. Test website dengan mengunjungi domain Anda: `https://www.namadomainanda.com`.

---

## 🛠 Troubleshooting (Masalah Umum)

- **Database Tidak Terhubung / "Koneksi Database Gagal":**
  Pastikan `DB_USER` dan `DB_PASS` di `config/database.php` sudah benar. Di lokal biasanya user `root` dan pass kosong. Di hosting wajib diisi.
- **Error 404 (Not Found) saat klik halaman:**
  Pastikan modul _rewrite_ Apache aktif (di XAMPP default aktif). Pastikan juga URL dasar (_base url_) di link navigasi sudah benar.
- **Tidak bisa upload gambar di Admin:**
  Pastikan folder `assets/uploads/` memiliki _permission_ yang benar (biasanya `755` untuk folder di hosting).
- **Blank White Screen (Layar Putih):**
  Ini biasanya karena error PHP yang disembunyikan. Coba cek file `error_log` di direktori yang sama, atau ubah konfigurasi PHP Anda untuk menampilkan error (_display_errors = On_ saat masa development).
