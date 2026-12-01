<?php
require_once __DIR__ . "/keamanan.php";
mulai_sesi_aman();
include "koneksi.php";

// Sudah login? langsung ke beranda
if (!empty($_SESSION["id_user"])) {
    header("Location: index.php");
    exit;
}

$pesanError  = "";
$pesanInfo   = "";
$usernameIsi = "";

if (($_GET["status"] ?? "") === "kedaluwarsa") {
    $pesanInfo = "Sesi Anda berakhir karena tidak ada aktivitas. Silakan masuk kembali.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $usernameIsi = trim($_POST["username"] ?? "");
    $password    = $_POST["password"] ?? "";
    $ip          = ip_klien();

    if (!csrf_valid($_POST["csrf"] ?? "")) {
        $pesanError = "Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.";
    } elseif ($usernameIsi === "" || $password === "") {
        $pesanError = "Username dan password wajib diisi.";
    } elseif (mb_strlen($usernameIsi) > 50 || strlen($password) > 1024) {
        $pesanError = "Username atau password salah.";
    } elseif (($sisaMenit = login_diblokir($koneksi, $usernameIsi, $ip)) > 0) {
        $pesanError = "Terlalu banyak percobaan gagal. Coba lagi sekitar " . $sisaMenit . " menit lagi.";
    } else {
        $stmt = mysqli_prepare($koneksi, "SELECT id_user, username, Password FROM user WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $usernameIsi);
        mysqli_stmt_execute($stmt);
        $hasil = mysqli_stmt_get_result($stmt);
        $user  = mysqli_fetch_assoc($hasil);
        mysqli_stmt_close($stmt);

        $cocok = false;
        $perluSimpanUlang = false;
        if ($user) {
            $cocok = verifikasi_password($password, $user["Password"], $perluSimpanUlang);
        } else {
            // Username tidak ada: tetap hitung hash agar waktu respons sama (cegah user enumeration)
            password_verify($password, HASH_PENGECOH);
        }

        if ($cocok) {
            // Upgrade otomatis: password lama (teks biasa) diganti hash saat login berhasil
            if ($perluSimpanUlang) {
                $hashBaru = hash_password($password);
                $upd = mysqli_prepare($koneksi, "UPDATE user SET Password = ? WHERE id_user = ?");
                mysqli_stmt_bind_param($upd, "si", $hashBaru, $user["id_user"]);
                mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);
            }
            bersihkan_gagal_login($koneksi, $usernameIsi, $ip);
            tandai_login_berhasil($user["id_user"], $user["username"]);

            catat_riwayat($koneksi, "Masuk ke sistem");

            header("Location: index.php");
            exit;
        }

        catat_gagal_login($koneksi, $usernameIsi, $ip);
        // Pesan sengaja disamakan agar tidak membocorkan apakah username ada atau tidak
        $pesanError = "Username atau password salah.";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Pusat Data Telkom Property</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="css/login.css?v=<?php echo time(); ?>">
</head>
<body class="login-page">

    <header class="login-header">
        <img src="img/logo-telkom-light.png" alt="Logo Telkom Property" class="login-logo">
        <a href="#" class="login-link-utama">Website Utama</a>
    </header>

    <main class="login-main">
        <section class="login-card">
            <h1>LOGIN</h1>
            <p class="login-sub">Silakan masuk untuk mengakses layanan.</p>

            <?php if ($pesanInfo !== ""): ?>
                <div class="login-error" role="status"><?= htmlspecialchars($pesanInfo) ?></div>
            <?php endif; ?>

            <?php if ($pesanError !== ""): ?>
                <div class="login-error" role="alert"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <label for="username">Username</label>
                <input type="text" id="username" name="username" placeholder="Masukkan username"
                       value="<?= htmlspecialchars($usernameIsi) ?>" required autofocus>

                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Masukkan password" required>

                <button type="submit" class="btn-masuk">Masuk</button>
            </form>

            <p class="login-bantuan">Lupa password? Hubungi administrator.</p>
        </section>
    </main>

</body>
</html>