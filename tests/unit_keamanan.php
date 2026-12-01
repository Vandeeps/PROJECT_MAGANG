<?php
// Uji unit fungsi keamanan. Jalankan dari folder proyek:  php tests/unit_keamanan.php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("Hanya untuk terminal."); }
require __DIR__ . "/../keamanan.php";

$lulus = 0; $gagal = 0;
function uji($nama, $kondisi) {
    global $lulus, $gagal;
    if ($kondisi) { $lulus++; echo "  [LULUS] $nama\n"; } else { $gagal++; echo "  [GAGAL] $nama\n"; }
}
function tmp($isi) { $p = tempnam(sys_get_temp_dir(), "uji"); file_put_contents($p, $isi); return $p; }
function png() {
    $c = function ($t, $d) { return pack("N", strlen($d)) . $t . $d . pack("N", crc32($t . $d)); };
    return "\x89PNG\r\n\x1a\n" . $c("IHDR", pack("NNCCCCC", 1, 1, 8, 2, 0, 0, 0)) . $c("IDAT", gzcompress("\x00\xff\x00\x00")) . $c("IEND", "");
}

echo "== Password ==\n";
uji("kebijakan: 'abc' terlalu pendek ditolak", kebijakan_password("abc") !== "");
uji("kebijakan: 'abcdefgh' tanpa angka ditolak", kebijakan_password("abcdefgh") !== "");
uji("kebijakan: '12345678' tanpa huruf ditolak", kebijakan_password("12345678") !== "");
uji("kebijakan: 'Aman1234' diterima", kebijakan_password("Aman1234") === "");
uji("kebijakan: 73 byte ditolak (batas bcrypt)", kebijakan_password(str_repeat("a1", 37)) !== "");
$h = hash_password("Rahasia99");
uji("hash_password menghasilkan bcrypt 60 karakter", strlen($h) === 60 && strpos($h, '$2y$') === 0);
uji("hash dua kali berbeda (salt acak)", $h !== hash_password("Rahasia99"));
uji("sudah_di_hash: hash=true, teks biasa=false", sudah_di_hash($h) && !sudah_di_hash("admin123"));
uji("verifikasi hash: password benar lolos", verifikasi_password("Rahasia99", $h, $r) === true && $r === false);
uji("verifikasi hash: password salah ditolak", verifikasi_password("salah", $h, $r) === false);
uji("verifikasi data lama (teks biasa): benar lolos + minta di-hash ulang", verifikasi_password("admin123", "admin123", $r) === true && $r === true);
uji("verifikasi data lama (teks biasa): salah ditolak", verifikasi_password("x", "admin123", $r) === false && $r === false);
uji("HASH_PENGECOH berformat bcrypt valid", sudah_di_hash(HASH_PENGECOH) && !password_verify("apa-saja", HASH_PENGECOH));

echo "== Validasi isi berkas ==\n";
uji("PDF asli diterima", periksa_isi_berkas(tmp("%PDF-1.4\n%%EOF"), "pdf") === "");
uji("teks berkedok .pdf ditolak", periksa_isi_berkas(tmp("bukan pdf"), "pdf") !== "");
uji("PNG asli diterima", periksa_isi_berkas(tmp(png()), "png") === "");
uji("PHP berkedok .jpg ditolak", periksa_isi_berkas(tmp("<?php system('id'); ?>"), "jpg") !== "");
uji("PNG berisi kode PHP ditolak", periksa_isi_berkas(tmp(png() . "<?php echo 1; ?>"), "png") !== "");
uji("teks berkedok .docx ditolak", periksa_isi_berkas(tmp("PK-palsu"), "docx") !== "");
uji("OLE (.doc) diterima", periksa_isi_berkas(tmp("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 64)), "doc") === "");
uji("DWG (AC1032) diterima", periksa_isi_berkas(tmp("AC1032" . str_repeat("\0", 64)), "dwg") === "");
uji("ekstensi tak dikenal (.php) ditolak", periksa_isi_berkas(tmp("x"), "php") !== "");

echo "== Pembersih & output aman ==\n";
uji("bersihkan_nama_file membuang path (../../etc/passwd)", bersihkan_nama_file("../../etc/passwd") === "passwd");
uji("bersihkan_nama_file membuang path gaya Windows", bersihkan_nama_file("C:\\x\\y\\laporan.pdf") === "laporan.pdf");
uji("bersihkan_nama_file membuang karakter kontrol", bersihkan_nama_file("a\r\nb.pdf") === "ab.pdf");
uji("bersihkan_nama_file memangkas > 150 karakter", mb_strlen(bersihkan_nama_file(str_repeat("x", 300))) === 150);
$j = js_arg("a');alert(1);//\"<script>&");
uji("js_arg: tanpa tanda petik tunggal/ganda/tag mentah di dalam nilai", !preg_match("/['<>&]/", $j) && substr_count($j, '"') === 2);
uji("js_arg: hasil dapat di-decode kembali persis", json_decode($j) === "a');alert(1);//\"<script>&");
uji("mime_dari_ekstensi: ekstensi tak dikenal -> octet-stream", mime_dari_ekstensi("php") === "application/octet-stream");

echo "== CSRF ==\n";
$_SESSION = [];
$t = csrf_token();
uji("token CSRF 64 heksadesimal", preg_match('/^[a-f0-9]{64}$/', $t) === 1);
uji("token yang sama diterima", csrf_valid($t));
uji("token salah / kosong / bukan string ditolak", !csrf_valid("salah") && !csrf_valid("") && !csrf_valid(null) && !csrf_valid(["x"]));

echo "\nHASIL: $lulus lulus, $gagal gagal\n";
exit($gagal === 0 ? 0 : 1);
