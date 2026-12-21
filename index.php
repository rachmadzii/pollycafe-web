
<?php
session_start();

// =============================================
// KEAMANAN LOGIN ADMIN
// =============================================
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

require_once "config/database.php";

// =============================================
// DATA ADMIN
// =============================================
$namaAdmin = $_SESSION['admin_username'] ?? 'Administrator';

// =============================================
// STATISTIK DASHBOARD
// =============================================
$totalMenu = (int) $pdo->query("
    SELECT COUNT(*) FROM menu
")->fetchColumn();

$totalBahan = (int) $pdo->query("
    SELECT COUNT(*) FROM ingredients
")->fetchColumn();

$stokMenipis = (int) $pdo->query("
    SELECT COUNT(*)
    FROM ingredients
    WHERE stok <= stok_minimum
")->fetchColumn();

$stokAman = $totalBahan - $stokMenipis;

// =============================================
// DATA TRANSAKSI STOK 7 HARI
// =============================================
$labelsGrafik = [];
$dataMasuk = [];
$dataKeluar = [];

$totalMasuk = 0;
$totalKeluar = 0;

for ($i = 6; $i >= 0; $i--) {
    $tanggal = date('Y-m-d', strtotime("-$i days"));

    $labelsGrafik[] = date('d/m', strtotime($tanggal));
    $dataMasuk[] = 0;
    $dataKeluar[] = 0;
}

try {
    $stmt = $pdo->query("
        SELECT
            DATE(created_at) AS tanggal,
            jenis,
            SUM(jumlah) AS total
        FROM stock_transactions
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
          AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
          AND jenis IN ('MASUK', 'KELUAR')
        GROUP BY DATE(created_at), jenis
        ORDER BY tanggal ASC
    ");

    $transaksi = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $tanggalGrafik = [];

    for ($i = 6; $i >= 0; $i--) {
        $tanggal = date('Y-m-d', strtotime("-$i days"));
        $tanggalGrafik[$tanggal] = count($tanggalGrafik);
    }

    foreach ($transaksi as $row) {
        $tanggal = $row['tanggal'];
        $jumlah = (float) $row['total'];

        if (!isset($tanggalGrafik[$tanggal])) {
            continue;
        }

        $index = $tanggalGrafik[$tanggal];

        if ($row['jenis'] === 'MASUK') {
            $dataMasuk[$index] = $jumlah;
            $totalMasuk += $jumlah;
        } elseif ($row['jenis'] === 'KELUAR') {
            $dataKeluar[$index] = $jumlah;
            $totalKeluar += $jumlah;
        }
    }

} catch (PDOException $e) {
    // Grafik tetap tampil jika transaksi belum tersedia.
}

// =============================================
// DATA BAHAN BAKU
// =============================================
$bahan = $pdo->query("
    SELECT *
    FROM ingredients
    ORDER BY nama ASC
")->fetchAll(PDO::FETCH_ASSOC);

// =============================================
// BAHAN YANG PERLU RESTOCK
// =============================================
$bahanRestock = $pdo->query("
    SELECT *
    FROM ingredients
    WHERE stok <= stok_minimum
    ORDER BY stok ASC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// =============================================
// FORMAT STOK
// =============================================
function formatStok($angka) {
    return rtrim(
        rtrim(number_format((float)$angka, 3, ',', '.'), '0'),
        ','
    );
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard Admin | Polly Cafe</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>

/* =============================================
   POLLY CAFE - BRAND COLOR
============================================= */

:root {
    --teal: #073F40;
    --teal-light: #145957;
    --teal-soft: #E9F0EC;

    --gold: #C5A365;
    --gold-light: #F4EBDD;

    --charcoal: #242B29;
    --ivory: #F5F2EA;
    --white: #FFFFFF;

    --muted: #858B82;
    --border: #EAE6DC;

    --green: #54745B;
    --red: #B66C5C;

    --shadow: 0 5px 22px rgba(7,63,64,.055);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--ivory);
    color: var(--charcoal);
}

/* =============================================
   SIDEBAR
============================================= */

.sidebar {
    width: 255px;
    height: 100vh;
    position: fixed;
    left: 0;
    top: 0;

    background: linear-gradient(
        160deg,
        #052F30,
        #073F40 65%,
        #104D49
    );

    padding: 27px 17px;
    color: white;
    z-index: 100;

    display: flex;
    flex-direction: column;

    box-shadow: 5px 0 25px rgba(0,0,0,.06);
}

/* LOGO */

.logo {
    display: flex;
    align-items: center;
    gap: 12px;

    padding: 0 10px;
    margin-bottom: 43px;
}

.logo-image {
    width: 48px;
    height: 48px;
    object-fit: contain;
    background: white;
    border-radius: 10px;
    padding: 4px;
}

.logo-text {
    color: white;
    font-family: 'Playfair Display', serif;
    font-size: 25px;
    font-weight: 700;
    letter-spacing: -.8px;
}

.logo p {
    font-size: 9px;
    color: #C5A365;
    margin-top: 4px;
    letter-spacing: 1.5px;
    font-weight: 700;
}

/* MENU */

.menu-label {
    font-size: 10px;
    font-weight: 700;
    color: #A9C0B7;
    letter-spacing: 1.5px;

    padding: 0 12px;
    margin-bottom: 13px;
}

.sidebar nav {
    flex: 1;
    overflow-y: auto;
}

.sidebar nav::-webkit-scrollbar {
    width: 4px;
}

.sidebar nav::-webkit-scrollbar-thumb {
    background: rgba(255,255,255,.2);
    border-radius: 10px;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 13px;

    padding: 13px 14px;
    margin-bottom: 7px;

    color: #D9E5DF;
    text-decoration: none;

    border-radius: 10px;
    font-size: 12px;
    font-weight: 500;

    transition: .3s;
}

.sidebar a:hover,
.sidebar a.active {
    background: rgba(197,163,101,.17);
    color: white;
}

.sidebar a.active {
    border-left: 3px solid var(--gold);
}

.nav-icon {
    width: 23px;
    text-align: center;
    font-size: 17px;
}

/* SIDEBAR FOOTER */

.sidebar-footer {
    background: rgba(255,255,255,.07);
    border: 1px solid rgba(197,163,101,.2);

    padding: 14px;
    border-radius: 12px;

    font-size: 11px;
    line-height: 1.7;
    color: #D9E5DF;

    flex-shrink: 0;
}

.sidebar-footer strong {
    color: var(--gold);
}

.logout {
    display: block;
    text-align: center;

    margin-top: 12px;
    padding: 9px;

    color: white !important;
    background: rgba(197,163,101,.17);

    border-radius: 8px;
    text-decoration: none;
}

.logout:hover {
    background: var(--gold) !important;
    color: var(--teal) !important;
}

/* =============================================
   MAIN CONTENT
============================================= */

.main {
    margin-left: 255px;
    padding: 28px 32px;
    min-height: 100vh;
}

/* TOPBAR */

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;

    margin-bottom: 27px;
}

.topbar h1 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 700;
    color: var(--teal);
}

.topbar p {
    font-size: 12px;
    color: var(--muted);
    margin-top: 7px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 11px;

    background: white;
    padding: 9px 15px;

    border-radius: 12px;
    border: 1px solid var(--border);

    box-shadow: var(--shadow);
}

.profile-icon {
    width: 38px;
    height: 38px;

    background: var(--teal-soft);
    color: var(--teal);

    border-radius: 11px;

    display: grid;
    place-items: center;

    font-size: 19px;
}

.profile strong {
    display: block;
    font-size: 12px;
    color: var(--teal);
}

.profile small {
    color: var(--muted);
    font-size: 10px;
}

/* =============================================
   WELCOME BANNER
============================================= */

.welcome {
    background: linear-gradient(
        110deg,
        #073F40,
        #145957
    );

    padding: 28px 30px;
    border-radius: 17px;

    color: white;
    margin-bottom: 27px;

    position: relative;
    overflow: hidden;

    border: 1px solid rgba(197,163,101,.35);
    box-shadow: 0 8px 25px rgba(7,63,64,.12);
}

.welcome::after {
    content: "";
    position: absolute;

    width: 240px;
    height: 240px;

    border: 1px solid rgba(197,163,101,.2);
    border-radius: 50%;

    right: -50px;
    top: -110px;
}

.welcome h2 {
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    margin-bottom: 9px;
    color: white;
}

.welcome p {
    color: #D9E5DF;
    font-size: 12px;
    line-height: 1.9;
}

.welcome .coffee {
    position: absolute;
    right: 45px;
    top: 15px;

    font-size: 70px;
    opacity: .9;
    z-index: 1;
    filter: sepia(.5);
}

/* =============================================
   SECTION TITLE
============================================= */

.section-title {
    font-family: 'Playfair Display', serif;
    font-size: 19px;
    font-weight: 700;

    color: var(--teal);
    margin-bottom: 16px;
}

/* =============================================
   STATISTICS CARDS
============================================= */

.cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
}

.card {
    background: white;
    padding: 20px;

    border-radius: 14px;
    border: 1px solid var(--border);

    box-shadow: var(--shadow);
    transition: .3s;
}

.card:hover {
    transform: translateY(-4px);
    box-shadow: 0 9px 25px rgba(7,63,64,.09);
}

.card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.card-icon {
    width: 43px;
    height: 43px;

    border-radius: 12px;

    display: grid;
    place-items: center;

    font-size: 20px;
}

.teal-bg {
    background: var(--teal-soft);
}

.gold-bg {
    background: var(--gold-light);
}

.green-bg {
    background: #E7EEE5;
}

.red-bg {
    background: #F6EAE5;
}

.card-top > span {
    color: var(--gold);
    font-size: 15px;
}

.card h3 {
    font-size: 11px;
    color: var(--muted);

    margin-top: 17px;
    font-weight: 600;
}

.card h1 {
    font-size: 27px;
    margin-top: 7px;
    color: var(--teal);
}

.card small {
    color: #A0A49C;
    font-size: 10px;
}

/* =============================================
   CHART AND RESTOCK
============================================= */

.middle {
    display: grid;
    grid-template-columns: 1.7fr 1fr;
    gap: 17px;

    margin-top: 22px;
}

.panel {
    background: white;
    padding: 21px;

    border-radius: 15px;
    border: 1px solid var(--border);

    box-shadow: var(--shadow);
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;

    margin-bottom: 18px;
}

.panel-header h2 {
    font-family: 'Playfair Display', serif;
    font-size: 16px;
    color: var(--teal);
}

.panel-header p {
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

.chart-container {
    position: relative;
    height: 235px;
    width: 100%;
}

/* RESTOCK */

.restock-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;

    padding: 14px 0;
    border-bottom: 1px solid var(--border);
}

.restock-item:last-child {
    border-bottom: none;
}

.restock-item strong {
    display: block;
    font-size: 11px;
    color: var(--charcoal);
}

.restock-item small {
    display: block;
    font-size: 10px;
    color: var(--muted);
    margin-top: 5px;
}

.restock-status {
    font-size: 9px;
    padding: 7px 10px;

    border-radius: 7px;

    background: var(--gold-light);
    color: #96733B;

    font-weight: 700;
    white-space: nowrap;
}

.restock-empty {
    text-align: center;
    color: var(--muted);

    padding: 35px 10px;
    font-size: 11px;
}

/* =============================================
   INVENTORY TABLE
============================================= */

.inventory {
    background: white;
    margin-top: 22px;
    padding: 22px;

    border-radius: 15px;
    border: 1px solid var(--border);

    box-shadow: var(--shadow);
}

.inventory-header {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 15px;
    margin-bottom: 18px;
}

.inventory-header h2 {
    font-family: 'Playfair Display', serif;
    font-size: 17px;
    color: var(--teal);
}

.inventory-header p {
    font-size: 10px;
    color: var(--muted);
    margin-top: 6px;
}

.search {
    padding: 11px 14px;

    border: 1px solid var(--border);
    border-radius: 9px;

    outline: none;
    font-family: 'DM Sans', sans-serif;
    font-size: 11px;

    width: 230px;
    transition: .3s;
}

.search:focus {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px rgba(197,163,101,.12);
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    text-align: left;

    background: #F5F3ED;
    color: var(--teal);

    font-size: 10px;
    padding: 14px 12px;

    font-weight: 700;
    letter-spacing: .3px;
}

td {
    padding: 14px 12px;

    border-bottom: 1px solid var(--border);
    font-size: 11px;
    color: var(--charcoal);
}

td:first-child {
    font-weight: 600;
}

tbody tr {
    transition: .2s;
}

tbody tr:hover {
    background: #FAF9F5;
}

.badge {
    padding: 6px 10px;

    border-radius: 20px;
    font-size: 9px;

    font-weight: 700;
    display: inline-block;

    white-space: nowrap;
}

.warning {
    color: #A66F35;
    background: #F7EDE1;
}

.normal {
    color: #42684B;
    background: #E6EFE6;
}

.empty {
    text-align: center;
    color: var(--muted);
    padding: 30px;
}

/* =============================================
   FOOTER
============================================= */

.footer {
    text-align: center;

    color: var(--muted);
    font-size: 10px;

    margin-top: 27px;
    padding-bottom: 15px;
}

/* =============================================
   RESPONSIVE
============================================= */

@media(max-width: 1100px) {

    .cards {
        grid-template-columns: repeat(2, 1fr);
    }

    .middle {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 700px) {

    .sidebar {
        width: 70px;
        padding: 20px 8px;
    }

    .logo {
        padding: 0;
        justify-content: center;
        margin-bottom: 30px;
    }

    .logo > div {
        display: none;
    }

    .logo-image {
        width: 43px;
        height: 43px;
    }

    .menu-label,
    .sidebar a span:not(.nav-icon),
    .sidebar-footer {
        display: none;
    }

    .sidebar a {
        justify-content: center;
        padding: 13px 5px;
    }

    .main {
        margin-left: 70px;
        padding: 18px 12px;
    }

    .cards {
        grid-template-columns: 1fr 1fr;
        gap: 9px;
    }

    .card {
        padding: 13px;
    }

    .card h1 {
        font-size: 22px;
    }

    .welcome {
        padding: 20px;
    }

    .welcome h2 {
        font-size: 19px;
    }

    .welcome .coffee {
        display: none;
    }

    .topbar {
        align-items: flex-start;
        gap: 10px;
    }

    .topbar h1 {
        font-size: 21px;
    }

    .profile {
        padding: 7px;
    }

    .profile small {
        display: none;
    }

    .inventory-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .search {
        width: 100%;
    }

    .panel,
    .inventory {
        padding: 15px;
    }

    .chart-container {
        height: 200px;
    }
}

@media(max-width: 380px) {
    .cards {
        grid-template-columns: 1fr;
    }
}

</style>
</head>

<body>

<!-- =============================================
     SIDEBAR
============================================= -->

<aside class="sidebar">

    <div class="logo">

        <img
            src="assets/logo-polly.png"
            alt="Polly Cafe"
            class="logo-image"
            onerror="this.style.display='none';"
        >

        <div>
            <div class="logo-text">Polly</div>
            <p>MANAGEMENT SYSTEM</p>
        </div>

    </div>

    <nav>

        <div class="menu-label">MENU UTAMA</div>

        <a href="index.php" class="active">
            <span class="nav-icon">▦</span>
            <span>Dashboard</span>
        </a>

        <a href="menu/index.php">
            <span class="nav-icon">☕</span>
            <span>Manajemen Menu</span>
        </a>

        <a href="ingredients/index.php">
            <span class="nav-icon">📦</span>
            <span>Manajemen Bahan Baku</span>
        </a>

        <a href="barang_masuk/index.php">
            <span class="nav-icon">📥</span>
            <span>Barang Masuk</span>
        </a>

        <a href="barang_keluar/index.php">
            <span class="nav-icon">📤</span>
            <span>Barang Keluar</span>
        </a>

        <a href="orders/index.php">
            <span class="nav-icon">📋</span>
            <span>Manajemen Pemesanan</span>
        </a>

    </nav>

    <div class="sidebar-footer">

        <strong>Polly Cafe</strong><br>

        Sistem Informasi Manajemen Stok Bahan Baku

        <a href="logout.php" class="logout">
            ↪ Logout
        </a>

    </div>

</aside>


<!-- =============================================
     MAIN CONTENT
============================================= -->

<main class="main">

    <!-- TOPBAR -->

    <div class="topbar">

        <div>
            <h1>Dashboard</h1>
            <p>Ringkasan informasi dan persediaan Polly Cafe</p>
        </div>

        <div class="profile">

            <div class="profile-icon">👤</div>

            <div>
                <strong>
                    <?= htmlspecialchars($namaAdmin) ?>
                </strong>

                <small>Administrator</small>
            </div>

        </div>

    </div>


    <!-- WELCOME -->

    <section class="welcome">

        <h2>Selamat Datang di Polly Cafe!</h2>

        <p>
            Kelola menu dan persediaan bahan baku dengan lebih mudah.
            <br>
            Pantau aktivitas stok dan kondisi persediaan Polly Cafe.
        </p>

        <div class="coffee">☕</div>

    </section>


    <!-- STATISTICS -->

    <h2 class="section-title">Ringkasan Persediaan</h2>

    <section class="cards">

        <div class="card">

            <div class="card-top">
                <div class="card-icon teal-bg">☕</div>
                <span>✦</span>
            </div>

            <h3>Total Menu</h3>

            <h1>
                <?= number_format($totalMenu, 0, ',', '.') ?>
            </h1>

            <small>Menu yang terdaftar</small>

        </div>


        <div class="card">

            <div class="card-top">
                <div class="card-icon gold-bg">📦</div>
                <span>✦</span>
            </div>

            <h3>Total Bahan Baku</h3>

            <h1>
                <?= number_format($totalBahan, 0, ',', '.') ?>
            </h1>

            <small>Bahan yang terdaftar</small>

        </div>


        <div class="card">

            <div class="card-top">
                <div class="card-icon green-bg">📥</div>
                <span>↗</span>
            </div>

            <h3>Barang Masuk</h3>

            <h1>
                <?= formatStok($totalMasuk) ?>
            </h1>

            <small>Jumlah transaksi 7 hari terakhir</small>

        </div>


        <div class="card">

            <div class="card-top">
                <div class="card-icon red-bg">📤</div>
                <span>↘</span>
            </div>

            <h3>Barang Keluar</h3>

            <h1>
                <?= formatStok($totalKeluar) ?>
            </h1>

            <small>Jumlah transaksi 7 hari terakhir</small>

        </div>

    </section>


    <!-- CHART DAN RESTOCK -->

    <section class="middle">

        <!-- CHART -->

        <div class="panel">

            <div class="panel-header">

                <div>
                    <h2>Arus Barang 7 Hari</h2>
                    <p>Perbandingan barang masuk dan barang keluar</p>
                </div>

            </div>

            <div class="chart-container">
                <canvas id="stockChart"></canvas>
            </div>

        </div>


        <!-- RESTOCK -->

        <div class="panel">

            <div class="panel-header">

                <div>
                    <h2>Segera Restock</h2>
                    <p>Bahan baku yang perlu ditambahkan</p>
                </div>

            </div>

            <?php if (count($bahanRestock) > 0): ?>

                <?php foreach ($bahanRestock as $item): ?>

                    <div class="restock-item">

                        <div>

                            <strong>
                                <?= htmlspecialchars($item['nama']) ?>
                            </strong>

                            <small>
                                Sisa <?= formatStok($item['stok']) ?>
                                <?= htmlspecialchars($item['satuan']) ?>

                                · Minimal
                                <?= formatStok($item['stok_minimum']) ?>
                            </small>

                        </div>

                        <span class="restock-status">
                            Restock
                        </span>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="restock-empty">

                    <div style="font-size:30px;margin-bottom:10px;color:#54745B;">
                        ✓
                    </div>

                    Semua stok bahan baku dalam kondisi aman.

                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- INVENTORY TABLE -->

    <section class="inventory">

        <div class="inventory-header">

            <div>
                <h2>Daftar Persediaan</h2>
                <p>Informasi jumlah dan kondisi stok bahan baku Polly Cafe</p>
            </div>

            <input
                type="text"
                id="searchInput"
                class="search"
                placeholder="🔍 Cari nama bahan..."
            >

        </div>


        <div class="table-wrap">

            <table id="stockTable">

                <thead>

                    <tr>
                        <th>NO</th>
                        <th>NAMA BAHAN</th>
                        <th>STOK SAAT INI</th>
                        <th>SATUAN</th>
                        <th>STOK MINIMUM</th>
                        <th>STATUS</th>
                    </tr>

                </thead>


                <tbody>

                <?php if (count($bahan) > 0): ?>

                    <?php foreach ($bahan as $i => $item): ?>

                        <tr>

                            <td><?= $i + 1 ?></td>

                            <td>
                                <?= htmlspecialchars($item['nama']) ?>
                            </td>

                            <td>
                                <strong>
                                    <?= formatStok($item['stok']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= htmlspecialchars($item['satuan']) ?>
                            </td>

                            <td>
                                <?= formatStok($item['stok_minimum']) ?>
                            </td>

                            <td>

                                <?php if ((float)$item['stok'] <= (float)$item['stok_minimum']): ?>

                                    <?php if ((float)$item['stok'] <= 0): ?>

                                        <span class="badge warning">
                                            Habis
                                        </span>

                                    <?php else: ?>

                                        <span class="badge warning">
                                            ⚠ Menipis
                                        </span>

                                    <?php endif; ?>

                                <?php else: ?>

                                    <span class="badge normal">
                                        ✓ Aman
                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            Belum ada data bahan baku.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- FOOTER -->

    <div class="footer">
        © <?= date('Y') ?> Polly Cafe | Management System
    </div>

</main>


<!-- =============================================
     JAVASCRIPT
============================================= -->

<script>

// =============================================
// GRAFIK STOK
// =============================================

const ctx = document.getElementById('stockChart');

new Chart(ctx, {

    type: 'bar',

    data: {

        labels: <?= json_encode($labelsGrafik) ?>,

        datasets: [

            {
                label: 'Barang Masuk',

                data: <?= json_encode($dataMasuk) ?>,

                backgroundColor: '#073F40',

                borderRadius: 5,

                barThickness: 13
            },

            {
                label: 'Barang Keluar',

                data: <?= json_encode($dataKeluar) ?>,

                backgroundColor: '#C5A365',

                borderRadius: 5,

                barThickness: 13
            }

        ]

    },

    options: {

        responsive: true,

        maintainAspectRatio: false,

        plugins: {

            legend: {

                position: 'top',
                align: 'end',

                labels: {

                    boxWidth: 9,
                    boxHeight: 9,

                    usePointStyle: true,
                    pointStyle: 'circle',

                    color: '#858B82',

                    font: {
                        size: 10
                    }

                }

            }

        },

        scales: {

            y: {

                beginAtZero: true,

                grid: {
                    color: '#EEEAE1'
                },

                border: {
                    display: false
                },

                ticks: {
                    color: '#858B82',
                    font: {
                        size: 9
                    }
                }

            },

            x: {

                grid: {
                    display: false
                },

                border: {
                    display: false
                },

                ticks: {
                    color: '#858B82',
                    font: {
                        size: 9
                    }
                }

            }

        }

    }

});


// =============================================
// PENCARIAN BAHAN BAKU
// =============================================

document.getElementById("searchInput")
.addEventListener("keyup", function() {

    let keyword = this.value.toLowerCase();

    let rows = document.querySelectorAll("#stockTable tbody tr");

    rows.forEach(function(row) {

        let text = row.textContent.toLowerCase();

        row.style.display = text.includes(keyword) ? "" : "none";

    });

});

</script>

</body>
</html>
