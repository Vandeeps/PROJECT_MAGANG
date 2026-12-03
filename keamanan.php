<?php
const SESI_IDLE_DETIK = 1800;
const SESI_MAKS_DETIK = 28800;
const SESI_REGENERASI = 900;
const LOGIN_MAKS_GAGAL = 5;
const LOGIN_MAKS_GAGAL_IP = 20;
const LOGIN_JENDELA_MENIT = 15;
const PASSWORD_MIN = 8;
const PASSWORD_MAKS_BYTE = 72;
const HASH_PENGECOH = '$2y$10$JbZ/TPt93P04n4xUziS9LeCMy0a/s1pkM0bl.ZSw6xw3SuOKZO/mi';

ini_set("display_errors", "0");
ini_set("log_errors", "1");

function koneksi_https() {
    return (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https");
}

function kirim_header_keamanan($tanpaCache = true) {
    if (headers_sent()) return;

    header("X-Content-Type-Options: nosniff");
    header("X-Frame-Options: SAMEORIGIN");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
    header("Cross-Origin-Opener-Policy: same-origin");
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com; "
        . "img-src 'self' data:; object-src 'none'; base-uri 'self'; "
        . "form-action 'self'; frame-ancestors 'self'");

    if (koneksi_https()) {
        header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
    }

    if ($tanpaCache) {
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Pragma: no-cache");
    }
}

function mulai_sesi_aman() {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set("session.use_strict_mode", "1");
        ini_set("session.use_only_cookies", "1");
        ini_set("session.use_trans_sid", "0");
        session_set_cookie_params([
            "lifetime" => 0,
            "path" => "/",
            "secure" => koneksi_https(),
            "httponly" => true,
            "samesite" => "Lax",
        ]);
        session_start();
    }

    kirim_header_keamanan();
}

function hancurkan_sesi() {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $p = session_get_cookie_params();
        setcookie(session_name(), "", time() - 42000, $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
    }

    session_destroy();
}

function tandai_login_berhasil($idUser, $username) {
    session_regenerate_id(true);
    $_SESSION["id_user"] = (int) $idUser;
    $_SESSION["username"] = $username;
    $_SESSION["login_waktu"] = time();
    $_SESSION["aktivitas_terakhir"] = time();
    $_SESSION["regenerasi_terakhir"] = time();
    unset($_SESSION["csrf"]);
}

function periksa_masa_sesi() {
    $sekarang = time();
    $idle = $sekarang - (int) ($_SESSION["aktivitas_terakhir"] ?? $sekarang);
    $umur = $sekarang - (int) ($_SESSION["login_waktu"] ?? $sekarang);

    if ($idle > SESI_IDLE_DETIK || $umur > SESI_MAKS_DETIK) {
        hancurkan_sesi();
        header("Location: login.php?status=kedaluwarsa");
        exit;
    }

    $_SESSION["aktivitas_terakhir"] = $sekarang;

    if ($sekarang - (int) ($_SESSION["regenerasi_terakhir"] ?? 0) > SESI_REGENERASI) {
        session_regenerate_id(true);
        $_SESSION["regenerasi_terakhir"] = $sekarang;
    }
}

function js_arg($nilai) {
    return json_encode((string) $nilai,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function is_admin() {
    return (int) ($_SESSION["id_user"] ?? 0) === 1;
}

function csrf_token() {
    if (empty($_SESSION["csrf"])) {
        $_SESSION["csrf"] = bin2hex(random_bytes(32));
    }

    return $_SESSION["csrf"];
}

function csrf_valid($token) {
    return !empty($_SESSION["csrf"]) && is_string($token) && hash_equals($_SESSION["csrf"], $token);
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, "UTF-8") . '">';
}

function hash_password($plain) {
    return password_hash($plain, PASSWORD_DEFAULT);
}

function sudah_di_hash($tersimpan) {
    return password_get_info((string) $tersimpan)["algoName"] !== "unknown";
}

function verifikasi_password($input, $tersimpan, &$perluSimpanUlang) {
    $perluSimpanUlang = false;
    $tersimpan = (string) $tersimpan;

    if (sudah_di_hash($tersimpan)) {
        $ok = password_verify($input, $tersimpan);
        if ($ok && password_needs_rehash($tersimpan, PASSWORD_DEFAULT)) {
            $perluSimpanUlang = true;
        }
        return $ok;
    }

    $ok = hash_equals($tersimpan, (string) $input);
    if ($ok) {
        $perluSimpanUlang = true;
    }

    return $ok;
}

function kebijakan_password($p) {
    if (strlen($p) < PASSWORD_MIN) return "Password minimal " . PASSWORD_MIN . " karakter.";
    if (strlen($p) > PASSWORD_MAKS_BYTE) return "Password maksimal " . PASSWORD_MAKS_BYTE . " karakter.";
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) {
        return "Password harus mengandung huruf dan angka.";
    }

    return "";
}

function ip_klien() {
    return substr($_SERVER["REMOTE_ADDR"] ?? "0.0.0.0", 0, 45);
}

function login_diblokir($koneksi, $username, $ip) {
    $jendela = LOGIN_JENDELA_MENIT;
    $sql = "SELECT
                SUM(CASE WHEN username = ? THEN 1 ELSE 0 END) AS gagal_user,
                COUNT(*) AS gagal_ip,
                MAX(CASE WHEN username = ? THEN UNIX_TIMESTAMP(waktu) END) AS terakhir_user,
                UNIX_TIMESTAMP(MAX(waktu)) AS terakhir_ip
            FROM percobaan_login
            WHERE ip = ? AND waktu > (NOW() - INTERVAL $jendela MINUTE)";

    $st = mysqli_prepare($koneksi, $sql);
    if (!$st) return 0;

    mysqli_stmt_bind_param($st, "sss", $username, $username, $ip);
    mysqli_stmt_execute($st);
    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);

    if (!$r) return 0;

    $sekarang = time();
    $sisaUser = 0;
    $sisaIp = 0;

    if ((int) ($r["gagal_user"] ?? 0) >= LOGIN_MAKS_GAGAL && !empty($r["terakhir_user"])) {
        $umurUser = max(0, $sekarang - (int) $r["terakhir_user"]);
        $sisaUser = max(0, (int) ceil((($jendela * 60) - $umurUser) / 60));
    }

    if ((int) ($r["gagal_ip"] ?? 0) >= LOGIN_MAKS_GAGAL_IP && !empty($r["terakhir_ip"])) {
        $umurIp = max(0, $sekarang - (int) $r["terakhir_ip"]);
        $sisaIp = max(0, (int) ceil((($jendela * 60) - $umurIp) / 60));
    }

    return max($sisaUser, $sisaIp);
}

function catat_gagal_login($koneksi, $username, $ip) {
    $username = mb_substr($username, 0, 255);
    $st = mysqli_prepare($koneksi, "INSERT INTO percobaan_login (username, ip) VALUES (?, ?)");

    if ($st) {
        mysqli_stmt_bind_param($st, "ss", $username, $ip);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }

    mysqli_query($koneksi, "DELETE FROM percobaan_login WHERE waktu < (NOW() - INTERVAL 1 DAY)");
}

function bersihkan_gagal_login($koneksi, $username, $ip) {
    $st = mysqli_prepare($koneksi, "DELETE FROM percobaan_login WHERE username = ? AND ip = ?");

    if ($st) {
        mysqli_stmt_bind_param($st, "ss", $username, $ip);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }
}

function bersihkan_nama_file($nama) {
    $nama = basename(str_replace("\\", "/", (string) $nama));
    $nama = preg_replace('/[\x00-\x1F\x7F]/u', "", $nama);
    return mb_substr($nama, 0, 150);
}

function periksa_isi_berkas($pathTmp, $ekstensi) {
    $fh = @fopen($pathTmp, "rb");
    if (!$fh) return "Berkas tidak dapat dibaca.";

    $kepala = fread($fh, 16);
    fclose($fh);
    $salah = "Isi berkas tidak sesuai dengan ekstensi ." . $ekstensi . ".";

    switch ($ekstensi) {
        case "pdf":
            return strncmp($kepala, "%PDF-", 5) === 0 ? "" : $salah;
        case "png":
            if (strncmp($kepala, "\x89PNG\r\n\x1a\n", 8) !== 0) return $salah;
            break;
        case "jpg":
        case "jpeg":
            if (strncmp($kepala, "\xFF\xD8\xFF", 3) !== 0) return $salah;
            break;
        case "doc":
        case "xls":
            return strncmp($kepala, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8) === 0 ? "" : $salah;
        case "docx":
        case "xlsx":
            if (strncmp($kepala, "PK\x03\x04", 4) !== 0) return $salah;
            if (class_exists("ZipArchive")) {
                $zip = new ZipArchive();
                if ($zip->open($pathTmp) !== true) return $salah;
                $wajib = ($ekstensi === "docx") ? "word/document.xml" : "xl/workbook.xml";
                $ada = ($zip->locateName("[Content_Types].xml") !== false)
                    && ($zip->locateName($wajib) !== false);
                $zip->close();
                if (!$ada) return $salah;
            }
            return "";
        case "dwg":
            return preg_match('/^AC[12][0-9.]{2,4}/', $kepala) ? "" : $salah;
        default:
            return "Tipe berkas tidak diizinkan.";
    }

    if (@getimagesize($pathTmp) === false) return $salah;
    $isi = @file_get_contents($pathTmp);
    if ($isi !== false && preg_match('/<\?(php|=)/i', $isi)) {
        return "Berkas gambar mengandung kode yang tidak diizinkan.";
    }

    return "";
}

function mime_dari_ekstensi($ekstensi) {
    $peta = [
        "pdf" => "application/pdf",
        "png" => "image/png",
        "jpg" => "image/jpeg",
        "jpeg" => "image/jpeg",
        "doc" => "application/msword",
        "xls" => "application/vnd.ms-excel",
        "docx" => "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
        "xlsx" => "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        "dwg" => "application/acad",
    ];

    return $peta[strtolower($ekstensi)] ?? "application/octet-stream";
}
