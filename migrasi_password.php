<?php
// Jalankan SEKALI lewat terminal:  php migrasi_password.php
// Mengubah semua password teks biasa di tabel user menjadi hash bcrypt.
// (Sebenarnya hash juga dibuat otomatis saat user login; skrip ini untuk menuntaskan sekaligus.)
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("Skrip ini hanya boleh dijalankan dari terminal.");
}
require __DIR__ . "/koneksi.php";   // juga melebarkan kolom Password menjadi VARCHAR(255)

$hasil = mysqli_query($koneksi, "SELECT id_user, username, Password FROM `user`");
$diubah = 0; $dilewati = 0;
while ($r = mysqli_fetch_assoc($hasil)) {
    if (sudah_di_hash($r["Password"])) { $dilewati++; continue; }
    $hash = hash_password($r["Password"]);
    $st = mysqli_prepare($koneksi, "UPDATE `user` SET Password = ? WHERE id_user = ?");
    mysqli_stmt_bind_param($st, "si", $hash, $r["id_user"]);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    $diubah++;
    echo "  di-hash: " . $r["username"] . PHP_EOL;
}
echo "Selesai. Diubah: $diubah, sudah berupa hash: $dilewati" . PHP_EOL;
