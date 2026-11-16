<?php
// Penjaga halaman: sertakan file ini di setiap halaman yang wajib login.
// Letakkan SEBELUM include "koneksi.php" supaya sesi sudah aktif saat catat_riwayat() dipanggil.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(["httponly" => true, "samesite" => "Lax"]);
    session_start();
}

if (empty($_SESSION["id_user"])) {
    header("Location: login.php");
    exit;
}

$namaPengguna = $_SESSION["username"] ?? "Pengguna";

// Token CSRF: dipakai pada form yang mengubah/menghapus data
function csrf_token() {
    if (empty($_SESSION["csrf"])) {
        $_SESSION["csrf"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf"];
}
function csrf_valid($token) {
    return !empty($_SESSION["csrf"]) && is_string($token) && hash_equals($_SESSION["csrf"], $token);
}
?>
