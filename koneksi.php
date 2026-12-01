<?php
require_once __DIR__ . "/keamanan.php";

// Kredensial dibaca dari environment / config.local.php (jangan commit file itu).
// Bawaan XAMPP (root tanpa password) hanya untuk pengembangan lokal.
$cfg = [
    "host" => getenv("DB_HOST") ?: "localhost",
    "user" => getenv("DB_USER") ?: "root",
    "pass" => getenv("DB_PASS") !== false ? getenv("DB_PASS") : "",
    "db"   => getenv("DB_NAME") ?: "tlpro",
];
if (is_file(__DIR__ . "/config.local.php")) {
    $cfg = array_merge($cfg, (array) include __DIR__ . "/config.local.php");
}

// PHP 8.1+ melempar exception saat koneksi gagal (dan membocorkan detail jika display_errors aktif),
// jadi ditangkap di sini. Pengaturan mode galat mysqli lainnya sengaja tidak diubah.
try {
    $koneksi = @mysqli_connect($cfg["host"], $cfg["user"], $cfg["pass"], $cfg["db"]);
    $galatKoneksi = $koneksi ? "" : mysqli_connect_error();
} catch (Throwable $e) {
    $koneksi = false;
    $galatKoneksi = $e->getMessage();
}

if (!$koneksi) {
    // Detail galat hanya ke log server, bukan ke layar pengguna
    error_log("Koneksi database gagal: " . $galatKoneksi);
    http_response_code(500);
    die("Layanan sedang tidak tersedia. Silakan hubungi administrator.");
}
unset($cfg);

mysqli_set_charset($koneksi, "utf8mb4");

// Tabel pencatat percobaan login gagal (anti brute-force)
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS percobaan_login (
    id       INT(10) NOT NULL AUTO_INCREMENT,
    username VARCHAR(255) NOT NULL,
    ip       VARCHAR(45) NOT NULL,
    waktu    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ip_waktu (ip, waktu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Kolom password harus cukup panjang untuk hash bcrypt (60 karakter)
$cekPw = mysqli_query($koneksi, "SELECT CHARACTER_MAXIMUM_LENGTH AS p FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND COLUMN_NAME = 'Password'");
$barisPw = $cekPw ? mysqli_fetch_assoc($cekPw) : null;
if ($barisPw && (int) $barisPw["p"] < 255) {
    mysqli_query($koneksi, "ALTER TABLE `user` MODIFY `Password` VARCHAR(255) NOT NULL");
}

// Tabel riwayat versi dokumen (dibuat otomatis jika belum ada)
// Kolom file & nama_file menyimpan "foto" file pada versi tersebut, supaya versi lama tetap bisa diunduh.
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS versi_dokumen (
    id_versi   INT(10) NOT NULL AUTO_INCREMENT,
    id_data    INT(5) NOT NULL,
    versi      VARCHAR(10) NOT NULL,
    username   VARCHAR(255) NOT NULL,
    waktu      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    perubahan  TEXT NOT NULL,
    file       VARCHAR(255) NULL,
    nama_file  VARCHAR(255) NULL,
    PRIMARY KEY (id_versi),
    KEY idx_id_data (id_data)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

// Migrasi: tabel versi_dokumen buatan versi sebelumnya belum punya kolom file & nama_file
$cekKolom = mysqli_query($koneksi, "SHOW COLUMNS FROM versi_dokumen LIKE 'file'");
if ($cekKolom && mysqli_num_rows($cekKolom) === 0) {
    mysqli_query($koneksi, "ALTER TABLE versi_dokumen
        ADD COLUMN file VARCHAR(255) NULL AFTER perubahan,
        ADD COLUMN nama_file VARCHAR(255) NULL AFTER file");
}

// Fungsi bantu: catat satu versi dokumen (v1.0, v1.1, ...)
// $file / $namaFile = file di server dan nama tampilannya pada versi ini
function catat_versi($koneksi, $id_data, $versi, $perubahan, $username = null, $waktu = null, $file = null, $namaFile = null) {
    $username = $username ?? ($_SESSION["username"] ?? "Sistem");
    $stmt = mysqli_prepare($koneksi,
        "INSERT INTO versi_dokumen (id_data, versi, username, waktu, perubahan, file, nama_file)
         VALUES (?, ?, ?, COALESCE(?, CURRENT_TIMESTAMP), ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "issssss", $id_data, $versi, $username, $waktu, $perubahan, $file, $namaFile);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

// Fungsi bantu: format waktu gaya Indonesia, contoh "12 Jan 2026, 14:32 WIB"
function format_waktu_indo($waktu) {
    $bulan = ["", "Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
    $t = strtotime($waktu);
    return date("d", $t) . " " . $bulan[(int) date("n", $t)] . " " . date("Y, H:i", $t) . " WIB";
}

// Struktur sesuai ERD: pastikan kolom relasi ada (jika migrasi SQL belum dijalankan)
function pastikan_kolom($koneksi, $tabel, $kolom, $definisi) {
    $r = mysqli_query($koneksi, "SHOW COLUMNS FROM `$tabel` LIKE '$kolom'");
    if ($r && mysqli_num_rows($r) === 0) {
        mysqli_query($koneksi, "ALTER TABLE `$tabel` ADD COLUMN `$kolom` $definisi");
    }
}
pastikan_kolom($koneksi, "data", "id_user", "INT(10) NULL");
pastikan_kolom($koneksi, "data", "id_kategori", "INT(5) NULL");
pastikan_kolom($koneksi, "riwayat", "id_user", "INT(10) NULL");
pastikan_kolom($koneksi, "riwayat", "id_data", "INT(5) NULL");

// Fungsi bantu: catat aktivitas ke tabel riwayat (id_user diambil dari sesi, id_data opsional)
function catat_riwayat($koneksi, $aksi, $id_data = null) {
    $id_user = $_SESSION["id_user"] ?? null;
    $stmt = mysqli_prepare($koneksi, "INSERT INTO riwayat (aksi, id_user, id_data) VALUES (?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "sii", $aksi, $id_user, $id_data);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}
?>
