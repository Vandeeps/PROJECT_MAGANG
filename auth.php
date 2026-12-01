<?php
// Penjaga halaman: sertakan file ini di setiap halaman yang wajib login.
// Letakkan SEBELUM include "koneksi.php" supaya sesi sudah aktif saat catat_riwayat() dipanggil.
require_once __DIR__ . "/keamanan.php";   // sesi aman, header keamanan, CSRF, dll.

mulai_sesi_aman();

if (empty($_SESSION["id_user"])) {
    header("Location: login.php");
    exit;
}

periksa_masa_sesi();   // timeout idle, masa hidup maksimum, rotasi ID sesi

$namaPengguna = $_SESSION["username"] ?? "Pengguna";
// csrf_token(), csrf_valid(), csrf_field() ada di keamanan.php
?>
