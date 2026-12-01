<?php
require_once __DIR__ . "/keamanan.php";
mulai_sesi_aman();
include "koneksi.php";

if (!empty($_SESSION["id_user"])) {
    catat_riwayat($koneksi, "Keluar dari sistem");
}

hancurkan_sesi();

header("Location: login.php");
exit;
