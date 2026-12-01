<?php
// Unduhan dokumen aktif: wajib login, dicatat ke riwayat. Berkas di uploads/ tidak bisa diakses langsung.
include "auth.php";
include "koneksi.php";

$id = (int) ($_GET["id"] ?? 0);

$stmt = mysqli_prepare($koneksi, "SELECT id_data, file, nama_file FROM data WHERE id_data = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$d = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$folder = realpath(__DIR__ . "/uploads");
$path   = ($d && !empty($d["file"])) ? realpath(__DIR__ . "/uploads/" . basename($d["file"])) : false;

// Pastikan berkas benar-benar berada di dalam folder uploads (anti path traversal)
if ($folder === false || $path === false || strpos($path, $folder . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404);
    echo "Dokumen tidak ditemukan.";
    exit;
}

$namaUnduh = ($d["nama_file"] !== null && $d["nama_file"] !== "") ? $d["nama_file"] : basename($d["file"]);
$namaAman  = str_replace(["\r", "\n", '"', "\\", "/"], "", $namaUnduh);
$ekstensi  = strtolower(pathinfo($path, PATHINFO_EXTENSION));

catat_riwayat($koneksi, "Mengunduh dokumen: " . $namaUnduh, (int) $d["id_data"]);

header("Content-Type: " . mime_dari_ekstensi($ekstensi));
header("Content-Disposition: attachment; filename=\"" . $namaAman . "\"; filename*=UTF-8''" . rawurlencode($namaAman));
header("Content-Length: " . filesize($path));
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store");
readfile($path);
exit;
