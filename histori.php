<?php
include "auth.php";
include "koneksi.php";

const PER_HALAMAN = 10;

// Jenis aksi: kata kunci pada teks riwayat -> label badge, warna
$JENIS_AKSI = [
    "unggah"      => ["label" => "Unggah dokumen", "cari" => "Mengunggah dokumen", "kelas" => "badge-oranye"],
    "update"      => ["label" => "Update dokumen", "cari" => "Memperbarui dokumen", "kelas" => "badge-oranye"],
    "unduh"       => ["label" => "Unduh dokumen",  "cari" => "Mengunduh ",          "kelas" => "badge-oranye"],
    "hapus"       => ["label" => "Hapus dokumen",  "cari" => "Menghapus dokumen",   "kelas" => "badge-merah"],
    "hapus_versi" => ["label" => "Hapus versi",    "cari" => "Menghapus riwayat ",  "kelas" => "badge-merah"],
    "password"    => ["label" => "Ubah password",  "cari" => "Mengubah password",   "kelas" => "badge-abu"],
    "masuk"       => ["label" => "Masuk",          "cari" => "Masuk ke sistem",     "kelas" => "badge-abu"],
    "keluar"      => ["label" => "Keluar",         "cari" => "Keluar dari sistem",  "kelas" => "badge-abu"],
];
$NAMA_HARI  = [1 => "Senin", 2 => "Selasa", 3 => "Rabu", 4 => "Kamis", 5 => "Jumat", 6 => "Sabtu", 7 => "Minggu"];
$NAMA_BULAN = ["", "Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];

function escape_like($teks) { return addcslashes($teks, "%_\\"); }

// ---------- 1. Baca filter ----------
$tglMulai   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET["tanggal_mulai"] ?? "") ? $_GET["tanggal_mulai"] : "";
$tglAkhir   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET["tanggal_akhir"] ?? "") ? $_GET["tanggal_akhir"] : "";
$jamMulai   = preg_match('/^\d{2}:\d{2}$/', $_GET["jam_mulai"] ?? "") ? $_GET["jam_mulai"] : "";
$jamAkhir   = preg_match('/^\d{2}:\d{2}$/', $_GET["jam_akhir"] ?? "") ? $_GET["jam_akhir"] : "";
$hari       = (int) ($_GET["hari"] ?? 0);
$hari       = ($hari >= 1 && $hari <= 7) ? $hari : 0;
$userFilter = trim($_GET["user"] ?? "");
$aksiFilter = array_key_exists($_GET["aksi"] ?? "", $JENIS_AKSI) ? $_GET["aksi"] : "";
$halaman    = max(1, (int) ($_GET["halaman"] ?? 1));

// ---------- 2. Susun WHERE ----------
$where = []; $tipe = ""; $param = [];
if ($tglMulai !== "") { $where[] = "DATE(r.waktu) >= ?"; $tipe .= "s"; $param[] = $tglMulai; }
if ($tglAkhir !== "") { $where[] = "DATE(r.waktu) <= ?"; $tipe .= "s"; $param[] = $tglAkhir; }
if ($jamMulai !== "" && $jamAkhir !== "") {
    if ($jamMulai <= $jamAkhir) { $where[] = "TIME(r.waktu) BETWEEN ? AND ?"; }
    else                        { $where[] = "(TIME(r.waktu) >= ? OR TIME(r.waktu) <= ?)"; }   // rentang melewati tengah malam
    $tipe .= "ss"; $param[] = $jamMulai . ":00"; $param[] = $jamAkhir . ":59";
} elseif ($jamMulai !== "") { $where[] = "TIME(r.waktu) >= ?"; $tipe .= "s"; $param[] = $jamMulai . ":00"; }
elseif ($jamAkhir !== "")   { $where[] = "TIME(r.waktu) <= ?"; $tipe .= "s"; $param[] = $jamAkhir . ":59"; }
if ($hari > 0) { $where[] = "WEEKDAY(r.waktu) = ?"; $tipe .= "i"; $param[] = $hari - 1; }
if ($userFilter !== "") {
    // data lama menulis nama user sebagai awalan "[admin] ..." pada teks aksi
    $where[] = "(u.username = ? OR r.aksi LIKE ?)";
    $tipe .= "ss"; $param[] = $userFilter; $param[] = escape_like("[" . $userFilter . "] ") . "%";
}
if ($aksiFilter !== "") { $where[] = "r.aksi LIKE ?"; $tipe .= "s"; $param[] = "%" . escape_like($JENIS_AKSI[$aksiFilter]["cari"]) . "%"; }
$sqlWhere = $where ? "WHERE " . implode(" AND ", $where) : "";

function jalankan($koneksi, $sql, $tipe, $param) {
    $st = mysqli_prepare($koneksi, $sql);
    if ($param) mysqli_stmt_bind_param($st, $tipe, ...$param);
    mysqli_stmt_execute($st);
    return $st;
}

// ---------- 3. Total & halaman ----------
$st = jalankan($koneksi, "SELECT COUNT(*) FROM riwayat r LEFT JOIN `user` u ON u.id_user = r.id_user $sqlWhere", $tipe, $param);
mysqli_stmt_bind_result($st, $total); mysqli_stmt_fetch($st); mysqli_stmt_close($st);
$totalHalaman = max(1, (int) ceil($total / PER_HALAMAN));
$halaman = min($halaman, $totalHalaman);
$offset  = ($halaman - 1) * PER_HALAMAN;

// ---------- 4. Ambil baris ----------
$st = jalankan($koneksi,
    "SELECT r.id_riwayat, r.aksi, r.waktu, r.id_data, u.username AS pengguna, d.id_data AS id_dokumen
     FROM riwayat r
     LEFT JOIN `user` u ON u.id_user = r.id_user
     LEFT JOIN data d ON d.id_data = r.id_data
     $sqlWhere
     ORDER BY r.waktu DESC, r.id_riwayat DESC LIMIT " . PER_HALAMAN . " OFFSET " . $offset, $tipe, $param);
$baris = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
mysqli_stmt_close($st);

// Keterangan perubahan (dari riwayat versi) untuk baris "Update dokumen"
$idDokumenUpdate = [];
foreach ($baris as $b) { if ($b["id_data"] && strpos($b["aksi"], $JENIS_AKSI["update"]["cari"]) !== false) $idDokumenUpdate[(int) $b["id_data"]] = true; }
$peta = [];
if ($idDokumenUpdate) {
    $in = implode(",", array_keys($idDokumenUpdate));   // sudah berupa integer
    $rv = mysqli_query($koneksi, "SELECT id_data, versi, perubahan FROM versi_dokumen WHERE id_data IN ($in)");
    while ($v = mysqli_fetch_assoc($rv)) { $peta[$v["id_data"] . "|" . $v["versi"]] = $v["perubahan"]; }
}

$daftarUser = array_column(mysqli_fetch_all(mysqli_query($koneksi, "SELECT username FROM `user` ORDER BY username"), MYSQLI_ASSOC), "username");

// ---------- 5. Fungsi tampilan ----------
function olah_baris($b, $JENIS_AKSI, $peta) {
    $aksi = $b["aksi"]; $pengguna = $b["pengguna"];
    if (preg_match('/^\[([^\]]+)\]\s*(.*)$/s', $aksi, $m)) { $pengguna = $pengguna ?: $m[1]; $aksi = $m[2]; }

    $jenis = null;
    foreach ($JENIS_AKSI as $k => $j) { if (strpos($aksi, $j["cari"]) !== false) { $jenis = $k; break; } }

    $nama = (($p = strpos($aksi, ": ")) !== false) ? trim(substr($aksi, $p + 2)) : "";
    $ket = $aksi; $sub = "";
    switch ($jenis) {
        case "unggah":  $ket = "Menambahkan dokumen " . $nama . "."; break;
        case "update":
            $versi = "";
            if (preg_match('/\s*\((v\d+\.\d+)\)\s*$/', $nama, $mv)) { $versi = $mv[1]; $nama = trim(substr($nama, 0, -strlen($mv[0]))); }
            $ket = $peta[($b["id_data"] ?? 0) . "|" . $versi] ?? "Memperbarui dokumen.";
            $sub = $nama . ($versi ? " · " . $versi : "");
            break;
        case "unduh":
            if (preg_match('/^Mengunduh (v\d+\.\d+) dokumen: (.*)$/s', $aksi, $mu)) { $ket = "Mengunduh " . $mu[1] . " dokumen " . trim($mu[2]) . "."; }
            break;
        case "hapus":       $ket = "Menghapus dokumen " . $nama . "."; break;
        case "hapus_versi":
            if (preg_match('/^Menghapus riwayat (v\d+\.\d+) dokumen: (.*)$/s', $aksi, $mh)) { $ket = "Menghapus riwayat versi " . $mh[1] . " dokumen " . trim($mh[2]) . "."; }
            break;
        case "password": $ket = "Mengubah password akun."; break;
        case "masuk":    $ket = "Berhasil masuk ke sistem."; break;
        case "keluar":   $ket = "Keluar dari sistem."; break;
    }
    return [
        "pengguna" => $pengguna ?: "Sistem",
        "badge" => $jenis ? $JENIS_AKSI[$jenis] : ["label" => "Aktivitas", "kelas" => "badge-abu"],
        "ket" => $ket, "sub" => $sub, "id_dokumen" => $b["id_dokumen"],
    ];
}

function url_halaman($p) { $q = $_GET; $q["halaman"] = $p; return "histori.php?" . http_build_query($q); }
$dari = $total ? $offset + 1 : 0;
$sampai = min($offset + PER_HALAMAN, $total);

// nomor halaman yang ditampilkan (dengan "...")
$nomor = array_unique(array_filter([1, $halaman - 1, $halaman, $halaman + 1, $totalHalaman], fn($n) => $n >= 1 && $n <= $totalHalaman));
sort($nomor);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>History - Pusat Data Telkom Property</title>
    <link rel="stylesheet" href="css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="css/update.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="css/history.css?v=<?php echo time(); ?>">

    <link rel="icon" type="image/png" href="img/ICON.png">
</head>
<body>

    <div class="dashboard-container">
        <!-- Sidebar Modular -->
        <?php include "includes/sidebar.php"; ?>

        <main class="main-content">
            <header class="main-header">
                <button class="btn-toggle" onclick="toggleSidebar()">☰ Menu</button>
                <span>Beranda / <strong>History</strong></span>
            </header>

            <div class="content-body">
                <h1 class="page-title">History</h1>
                <p class="page-sub">Telusuri aktivitas user dan riwayat perubahan dokumen dalam satu tempat.</p>

                <!-- Filter aktivitas -->
                <div class="kartu">
                    <h2 class="judul-kartu" style="margin-bottom: 16px;">Filter aktivitas</h2>
                    <form method="get" action="histori.php">
                        <div class="filter-grid">
                            <div>
                                <label class="judul-isian" for="tanggal_mulai">Tanggal mulai</label>
                                <input type="date" id="tanggal_mulai" name="tanggal_mulai" class="isian" value="<?= htmlspecialchars($tglMulai) ?>">
                            </div>
                            <div>
                                <label class="judul-isian" for="tanggal_akhir">Tanggal akhir</label>
                                <input type="date" id="tanggal_akhir" name="tanggal_akhir" class="isian" value="<?= htmlspecialchars($tglAkhir) ?>">
                            </div>
                            <div>
                                <label class="judul-isian" for="jam_mulai">Jam mulai (WIB)</label>
                                <input type="time" id="jam_mulai" name="jam_mulai" class="isian" value="<?= htmlspecialchars($jamMulai) ?>">
                            </div>
                            <div>
                                <label class="judul-isian" for="jam_akhir">Jam akhir (WIB)</label>
                                <input type="time" id="jam_akhir" name="jam_akhir" class="isian" value="<?= htmlspecialchars($jamAkhir) ?>">
                            </div>
                            <div>
                                <label class="judul-isian" for="hari">Hari</label>
                                <select id="hari" name="hari" class="isian">
                                    <option value="">Semua hari</option>
                                    <?php foreach ($NAMA_HARI as $n => $h): ?>
                                        <option value="<?= $n ?>" <?= $hari === $n ? "selected" : "" ?>><?= $h ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="judul-isian" for="user">Nama user</label>
                                <select id="user" name="user" class="isian">
                                    <option value="">Semua user</option>
                                    <?php foreach ($daftarUser as $u): ?>
                                        <option value="<?= htmlspecialchars($u) ?>" <?= $userFilter === $u ? "selected" : "" ?>><?= htmlspecialchars($u) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="lebar-2">
                                <label class="judul-isian" for="aksi">Aksi</label>
                                <select id="aksi" name="aksi" class="isian">
                                    <option value="">Semua aksi</option>
                                    <?php foreach ($JENIS_AKSI as $k => $j): ?>
                                        <option value="<?= $k ?>" <?= $aksiFilter === $k ? "selected" : "" ?>><?= $j["label"] ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="filter-footer">
                            <small class="bantuan">Kosongkan tanggal untuk menampilkan semua periode.</small>
                            <div class="aksi-filter">
                                <a href="histori.php" class="tombol tombol-batal">Reset</a>
                                <button type="submit" class="tombol tombol-simpan">Terapkan filter</button>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Riwayat aktivitas -->
                <div class="kartu">
                    <h2 class="judul-kartu">Riwayat aktivitas</h2>
                    <p class="sub-kartu">Nama user, waktu, dan keterangan aksi yang dilakukan.</p>

                    <div class="tabel-bungkus">
                        <table class="tabel-versi tabel-aktivitas">
                            <thead>
                                <tr>
                                    <th>Nama user</th>
                                    <th>Tanggal / hari</th>
                                    <th>Jam (WIB)</th>
                                    <th>Aksi</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$baris): ?>
                                    <tr><td colspan="5" class="kosong">Tidak ada aktivitas yang sesuai filter.</td></tr>
                                <?php else: foreach ($baris as $b): $o = olah_baris($b, $JENIS_AKSI, $peta); $t = strtotime($b["waktu"]); ?>
                                    <tr>
                                        <td class="nama-user"><?= htmlspecialchars($o["pengguna"]) ?></td>
                                        <td>
                                            <span class="tgl-utama"><?= date("d", $t) . " " . $NAMA_BULAN[(int) date("n", $t)] . " " . date("Y", $t) ?></span>
                                            <span class="tgl-hari"><?= $NAMA_HARI[(int) date("N", $t)] ?></span>
                                        </td>
                                        <td><?= date("H:i", $t) ?></td>
                                        <td><span class="badge-aksi <?= $o["badge"]["kelas"] ?>"><?= htmlspecialchars($o["badge"]["label"]) ?></span></td>
                                        <td>
                                            <span class="ket-teks"><?= htmlspecialchars($o["ket"]) ?></span>
                                            <?php if ($o["sub"] !== "" || $o["id_dokumen"]): ?>
                                                <span class="ket-sub">
                                                    <?= htmlspecialchars($o["sub"]) ?>
                                                    <?php if ($o["id_dokumen"]): ?>
                                                        <?= $o["sub"] !== "" ? " · " : "" ?><a href="update_dokumen.php?id=<?= (int) $o["id_dokumen"] ?>">Lihat dokumen</a>
                                                    <?php endif; ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="paging">
                        <span><?= $total ? "Menampilkan {$dari}–{$sampai} dari {$total} aktivitas" : "Tidak ada aktivitas" ?></span>
                        <div class="paging-tombol">
                            <a class="pg-btn <?= $halaman <= 1 ? "mati" : "" ?>" href="<?= url_halaman(max(1, $halaman - 1)) ?>">Sebelumnya</a>
                            <?php $prev = 0; foreach ($nomor as $n): ?>
                                <?php if ($n - $prev > 1): ?><span class="pg-gap">…</span><?php endif; ?>
                                <a class="pg-btn <?= $n === $halaman ? "aktif" : "" ?>" href="<?= url_halaman($n) ?>"><?= $n ?></a>
                            <?php $prev = $n; endforeach; ?>
                            <a class="pg-btn <?= $halaman >= $totalHalaman ? "mati" : "" ?>" href="<?= url_halaman(min($totalHalaman, $halaman + 1)) ?>">Berikutnya</a>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        function toggleSidebar() {
            document.getElementById("sidebarNav").classList.toggle("collapsed");
        }
        function toggleDropup(event) {
            event.stopPropagation();
            document.getElementById("dropupMenu").classList.toggle("active");
        }
        window.onclick = function() {
            let dropup = document.getElementById("dropupMenu");
            if (dropup && dropup.classList.contains("active")) dropup.classList.remove("active");
        }
    </script>
</body>
</html>
