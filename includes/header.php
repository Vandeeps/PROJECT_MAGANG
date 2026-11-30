<?php
// Nilai default dapat ditimpa oleh halaman sebelum file ini dipanggil.
$pageTitle = $pageTitle ?? "Pusat Data Telkom Property";
$breadcrumb = $breadcrumb ?? "Beranda";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, "UTF-8") ?></title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="img/ICON.png">

    <link rel="stylesheet" href="css/style.css?v=<?= time() ?>">
</head>
<body>
    <div class="dashboard-container">
        <?php include __DIR__ . "/sidebar.php"; ?>

        <main class="main-content">
            <header class="main-header">
                <button class="btn-toggle" onclick="toggleSidebar()">☰ Menu</button>
                <span><?= htmlspecialchars($breadcrumb, ENT_QUOTES, "UTF-8") ?></span>
            </header>