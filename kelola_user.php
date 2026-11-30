<?php
include "auth.php";
include "koneksi.php";

$idUserLogin = (int) ($_SESSION["id_user"] ?? 0);
if ($idUserLogin !== 1) {
    http_response_code(403);
    header("Location: dokumen.php?status=ditolak");
    exit;
}

$pesanError  = "";
$pesanSukses = "";

if (($_GET["status"] ?? "") === "user_ditambah") {
    $pesanSukses = "Akun user baru berhasil dibuat.";
} elseif (($_GET["status"] ?? "") === "password_diubah") {
    $pesanSukses = "Password akun berhasil diperbarui.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_valid($_POST["csrf"] ?? "")) {
        $pesanError = "Token keamanan tidak valid. Silakan muat ulang halaman.";
    } else {
        $aksi = $_POST["aksi"] ?? "";

        // 1. Tambah User Baru
        if ($aksi === "tambah_user") {
            $usernameBaru = trim($_POST["username"] ?? "");
            $passwordBaru = trim($_POST["password"] ?? "");

            if ($usernameBaru === "" || $passwordBaru === "") {
                $pesanError = "Username dan password wajib diisi.";
            } elseif (mb_strlen($usernameBaru) > 50) {
                $pesanError = "Username maksimal 50 karakter.";
            } elseif (mb_strlen($passwordBaru) < 4) {
                $pesanError = "Password minimal 4 karakter.";
            } else {
                $qCek = mysqli_prepare($koneksi, "SELECT id_user FROM `user` WHERE username = ?");
                mysqli_stmt_bind_param($qCek, "s", $usernameBaru);
                mysqli_stmt_execute($qCek);
                mysqli_stmt_store_result($qCek);
                $sudahAda = mysqli_stmt_num_rows($qCek) > 0;
                mysqli_stmt_close($qCek);

                if ($sudahAda) {
                    $pesanError = "Username sudah digunakan, silakan pilih username lain.";
                } else {
                    $qIns = mysqli_prepare($koneksi, "INSERT INTO `user` (username, password) VALUES (?, ?)");
                    mysqli_stmt_bind_param($qIns, "ss", $usernameBaru, $passwordBaru);
                    if (mysqli_stmt_execute($qIns)) {
                        mysqli_stmt_close($qIns);
                        catat_riwayat($koneksi, "Membuat akun user baru: " . $usernameBaru);
                        header("Location: kelola_user.php?status=user_ditambah");
                        exit;
                    } else {
                        mysqli_stmt_close($qIns);
                        $pesanError = "Gagal menyimpan user baru ke database.";
                    }
                }
            }
        }

        // 2. Edit / Ganti Password User
        if ($aksi === "ubah_password") {
            $idTarget     = (int) ($_POST["id_user"] ?? 0);
            $passwordBaru = trim($_POST["password_baru"] ?? "");

            if ($idTarget <= 0 || $passwordBaru === "") {
                $pesanError = "Data user atau password baru tidak valid.";
            } elseif (mb_strlen($passwordBaru) < 4) {
                $pesanError = "Password baru minimal 4 karakter.";
            } else {
                $qNama = mysqli_prepare($koneksi, "SELECT username FROM `user` WHERE id_user = ?");
                mysqli_stmt_bind_param($qNama, "i", $idTarget);
                mysqli_stmt_execute($qNama);
                $rowTarget = mysqli_fetch_assoc(mysqli_stmt_get_result($qNama));
                mysqli_stmt_close($qNama);

                if (!$rowTarget) {
                    $pesanError = "Akun user tidak ditemukan.";
                } else {
                    $qUpd = mysqli_prepare($koneksi, "UPDATE `user` SET password = ? WHERE id_user = ?");
                    mysqli_stmt_bind_param($qUpd, "si", $passwordBaru, $idTarget);
                    if (mysqli_stmt_execute($qUpd)) {
                        mysqli_stmt_close($qUpd);
                        catat_riwayat($koneksi, "Mengubah password akun: " . $rowTarget["username"]);
                        header("Location: kelola_user.php?status=password_diubah");
                        exit;
                    } else {
                        mysqli_stmt_close($qUpd);
                        $pesanError = "Gagal memperbarui password.";
                    }
                }
            }
        }
    }
}

$daftarUser = mysqli_fetch_all(
    mysqli_query($koneksi, "SELECT id_user, username, password FROM `user` ORDER BY id_user ASC"),
    MYSQLI_ASSOC
);

$pageTitle  = "List User – Pusat Data Telkom Property";
$breadcrumb = "Beranda / List User";
include "includes/header.php";
?>

            <div class="content-body">
                <h1 class="page-title">Manajemen Akun &amp; List User</h1>

                <?php if ($pesanSukses !== ""): ?>
                    <div style="background:#e8f5e9;color:#2e7d32;padding:10px 14px;border-radius:6px;margin-bottom:12px;">
                        <?= htmlspecialchars($pesanSukses) ?>
                    </div>
                <?php endif; ?>

                <?php if ($pesanError !== ""): ?>
                    <div style="background:#ffebee;color:#c62828;padding:10px 14px;border-radius:6px;margin-bottom:12px;">
                        <?= htmlspecialchars($pesanError) ?>
                    </div>
                <?php endif; ?>

                <div class="top-bar-controls">
                    <div class="search-box">
                        <input type="text" id="kotakCariUser" placeholder="Cari username..." onkeyup="cariUser()">
                    </div>
                    <div>
                        <button type="button" class="btn-filter" onclick="bukaModalTambahUser()">+ Create User Baru</button>
                    </div>
                </div>

                <div class="table-container">
                    <table id="tabelUser">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Role</th>
                                <th>Password</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($daftarUser) === 0): ?>
                                <tr><td colspan="5" style="text-align: center;">Belum ada data user.</td></tr>
                            <?php else: foreach ($daftarUser as $u):
                                $uid = (int) $u["id_user"];
                                $roleLabel = ($uid === 1) ? "Admin" : "User";
                            ?>
                                <tr>
                                    <td><?= $uid ?></td>
                                    <td><strong><?= htmlspecialchars($u["username"]) ?></strong></td>
                                    <td>
                                        <?php if ($uid === 1): ?>
                                            <span style="background:#8b0000;color:#fff;padding:3px 8px;border-radius:4px;font-size:12px;">Admin</span>
                                        <?php else: ?>
                                            <span style="background:#e0e0e0;color:#333;padding:3px 8px;border-radius:4px;font-size:12px;">User</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:8px;">
                                            <code id="pwText_<?= $uid ?>" data-pw="<?= htmlspecialchars($u["password"], ENT_QUOTES) ?>" style="background:#f4f4f4;color:#222;padding:3px 8px;border-radius:4px;">••••••••</code>
                                            <button type="button" class="btn-action btn-detail-popup" style="padding:4px 8px;font-size:12px;" onclick="toggleLihatPassword(<?= $uid ?>, this)">Lihat</button>
                                        </div>
                                    </td>
                                    <td>
                                        <button type="button" class="btn-action btn-update" onclick="bukaModalEditPassword(<?= $uid ?>, '<?= htmlspecialchars($u["username"], ENT_QUOTES) ?>', '<?= htmlspecialchars($u["password"], ENT_QUOTES) ?>')">Edit Password</button>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Modal Create User Baru -->
    <div id="modalTambahUser" class="modal-overlay">
        <div class="modal-box" style="max-width: 420px; text-align: left;">
            <div class="modal-header" style="color: #8b0000; font-weight: bold; border-bottom: 1px solid #eee; padding-bottom: 8px; margin-bottom: 12px;">Create User Baru</div>
            <form method="POST" action="kelola_user.php">
                <input type="hidden" name="aksi" value="tambah_user">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                <div class="modal-body" style="font-size: 14px;">
                    <div style="margin-bottom: 12px;">
                        <label style="display: block; font-weight: 600; margin-bottom: 4px;">Username:</label>
                        <input type="text" name="username" maxlength="50" required placeholder="Masukkan username baru..." style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
                    </div>
                    <div style="margin-bottom: 12px;">
                        <label style="display: block; font-weight: 600; margin-bottom: 4px;">Password:</label>
                        <input type="text" name="password" minlength="4" required placeholder="Masukkan password awal..." style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
                    </div>
                    <small style="color: #666;">Akun baru otomatis mendapat ID &ge; 2 dengan hak akses <strong>User</strong>.</small>
                </div>
                <div class="modal-footer" style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 15px;">
                    <button type="button" class="btn-modal-cancel" onclick="tutupModalTambahUser()">Batal</button>
                    <button type="submit" class="btn-modal-confirm" style="padding: 8px 16px; border: none; cursor: pointer; border-radius: 4px;">Simpan User</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Password User -->
    <div id="modalEditPassword" class="modal-overlay">
        <div class="modal-box" style="max-width: 420px; text-align: left;">
            <div class="modal-header" style="color: #8b0000; font-weight: bold; border-bottom: 1px solid #eee; padding-bottom: 8px; margin-bottom: 12px;">Edit Password Akun</div>
            <form method="POST" action="kelola_user.php">
                <input type="hidden" name="aksi" value="ubah_password">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="id_user" id="editIdUser" value="">
                <div class="modal-body" style="font-size: 14px;">
                    <p style="margin-bottom: 10px;">Akun: <strong id="editUsernameLabel">-</strong></p>
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; font-weight: 600; margin-bottom: 4px;">Password Saat Ini:</label>
                        <input type="text" id="editPasswordLama" readonly style="width: 100%; padding: 8px; border: 1px solid #ddd; background: #f5f5f5; color: #333; border-radius: 4px;">
                    </div>
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; font-weight: 600; margin-bottom: 4px;">Password Baru:</label>
                        <input type="text" name="password_baru" id="editPasswordBaru" minlength="4" required placeholder="Masukkan password baru..." style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
                    </div>
                </div>
                <div class="modal-footer" style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 15px;">
                    <button type="button" class="btn-modal-cancel" onclick="tutupModalEditPassword()">Batal</button>
                    <button type="submit" class="btn-modal-confirm" style="padding: 8px 16px; border: none; cursor: pointer; border-radius: 4px;">Simpan Password</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function toggleSidebar() { document.getElementById("sidebarNav").classList.toggle("collapsed"); }
        function toggleDropup(event) { event.stopPropagation(); document.getElementById("dropupMenu").classList.toggle("active"); }
        window.onclick = function() {
            let dropup = document.getElementById("dropupMenu");
            if (dropup && dropup.classList.contains("active")) dropup.classList.remove("active");
        }

        function cariUser() {
            const filter = document.getElementById("kotakCariUser").value.toLowerCase();
            const tr = document.getElementById("tabelUser").getElementsByTagName("tr");
            for (let i = 1; i < tr.length; i++) {
                const td = tr[i].getElementsByTagName("td")[1];
                if (td) {
                    const teks = (td.textContent || td.innerText).toLowerCase();
                    tr[i].style.display = teks.indexOf(filter) > -1 ? "" : "none";
                }
            }
        }

        function toggleLihatPassword(idUser, btn) {
            const el = document.getElementById("pwText_" + idUser);
            const asli = el.getAttribute("data-pw");
            if (el.innerText === "••••••••") {
                el.innerText = asli;
                btn.innerText = "Sembunyikan";
            } else {
                el.innerText = "••••••••";
                btn.innerText = "Lihat";
            }
        }

        function bukaModalTambahUser() {
            document.getElementById("modalTambahUser").classList.add("active");
        }
        function tutupModalTambahUser() {
            document.getElementById("modalTambahUser").classList.remove("active");
        }

        function bukaModalEditPassword(idUser, username, passwordLama) {
            document.getElementById("editIdUser").value = idUser;
            document.getElementById("editUsernameLabel").innerText = username;
            document.getElementById("editPasswordLama").value = passwordLama;
            document.getElementById("editPasswordBaru").value = "";
            document.getElementById("modalEditPassword").classList.add("active");
        }
        function tutupModalEditPassword() {
            document.getElementById("modalEditPassword").classList.remove("active");
        }
    </script>
</body>
</html>