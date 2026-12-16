
<?php
session_start();
require_once "../config/database.php";

// =====================================
// KEAMANAN: KHUSUS AKUN PEMILIK
// =====================================
if (
    !isset($_SESSION['owner_id']) ||
    ($_SESSION['role'] ?? '') !== 'PEMILIK'
) {
    header("Location: ../login.php");
    exit;
}

$namaPemilik = $_SESSION['owner_nama'] ?? 'Pemilik Polly Cafe';

// =====================================
// MENGAMBIL DATA STATISTIK
// =====================================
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

$totalPesanan = (int) $pdo->query("
    SELECT COUNT(*) FROM orders
")->fetchColumn();

// Ringkasan status pesanan
$ringkasanStatus = [
    'PENDING' => 0,
    'PROSES' => 0,
    'SELESAI' => 0,
    'BATAL' => 0
];

$stmtStatus = $pdo->query("
    SELECT status, COUNT(*) AS jumlah
    FROM orders
    GROUP BY status
");

foreach ($stmtStatus->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $status = strtoupper($row['status']);

    if (isset($ringkasanStatus[$status])) {
        $ringkasanStatus[$status] = (int) $row['jumlah'];
    }
}

// =====================================
// MENGAMBIL DAFTAR STOK MENIPIS
// =====================================
$stmtBahan = $pdo->query("
    SELECT nama, stok, satuan, stok_minimum
    FROM ingredients
    WHERE stok <= stok_minimum
    ORDER BY (stok_minimum - stok) DESC, nama ASC
    LIMIT 8
");

$bahanMenipis = $stmtBahan->fetchAll(PDO::FETCH_ASSOC);

// =====================================
// MENGAMBIL 5 PESANAN TERBARU
// =====================================
$stmtPesanan = $pdo->query("
    SELECT
        o.id,
        o.nomor_pesanan,
        o.status,
        o.total_harga,
        o.created_at,
        t.nomor_meja
    FROM orders o
    LEFT JOIN tables t ON o.table_id = t.id
    ORDER BY o.created_at DESC
    LIMIT 5
");

$pesananTerbaru = $stmtPesanan->fetchAll(PDO::FETCH_ASSOC);

// =====================================
// FUNGSI FORMAT
// =====================================
function rupiahOwner($angka) {
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function statusOwner($status) {
    return match (strtoupper($status)) {
        'PENDING' => 'Menunggu',
        'PROSES' => 'Diproses',
        'SELESAI' => 'Selesai',
        'BATAL' => 'Dibatalkan',
        default => $status
    };
}

function kelasStatusOwner($status) {
    return match (strtoupper($status)) {
        'PENDING' => 'pending',
        'PROSES' => 'proses',
        'SELESAI' => 'selesai',
        'BATAL' => 'batal',
        default => 'pending'
    };
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard Pemilik | Polly Cafe</title>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', sans-serif;
    background: #f5f6fc;
    color: #252943;
}

/* SIDEBAR */
.sidebar {
    width: 255px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: linear-gradient(160deg, #293b83, #6745a5);
    padding: 28px 18px;
    color: white;
    z-index: 10;
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 10px;
    margin-bottom: 45px;
}

.logo-icon {
    width: 43px;
    height: 43px;
    background: rgba(255,255,255,.18);
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 23px;
}

.logo h2 {
    font-size: 20px;
    font-weight: 800;
}

.logo p {
    font-size: 10px;
    color: #d9d5f5;
    margin-top: 3px;
}

.menu-label {
    color: #c5c3e7;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.5px;
    padding: 0 12px;
    margin-bottom: 13px;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 13px;
    color: #e7e5fa;
    text-decoration: none;
    padding: 14px;
    margin-bottom: 8px;
    border-radius: 11px;
    font-size: 13px;
    font-weight: 500;
    transition: .3s;
}

.sidebar a:hover,
.sidebar a.active {
    background: rgba(255,255,255,.17);
    color: white;
}

.sidebar a.active {
    border-left: 3px solid white;
}

.nav-icon {
    font-size: 19px;
    width: 23px;
    text-align: center;
}

.sidebar-footer {
    position: absolute;
    bottom: 22px;
    left: 25px;
    right: 25px;
    background: rgba(255,255,255,.12);
    padding: 14px;
    border-radius: 12px;
    font-size: 11px;
    line-height: 1.7;
    color: #e8e4ff;
}

/* MAIN */
.main {
    margin-left: 255px;
    padding: 30px 35px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 30px;
}

.topbar h1 {
    font-size: 25px;
    font-weight: 800;
}

.topbar p {
    color: #9295a9;
    font-size: 12px;
    margin-top: 7px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
    background: white;
    padding: 10px 16px;
    border-radius: 12px;
    box-shadow: 0 3px 15px rgba(40,40,80,.04);
}

.profile-icon {
    width: 38px;
    height: 38px;
    border-radius: 12px;
    background: #eee9ff;
    display: grid;
    place-items: center;
    font-size: 19px;
}

.profile strong {
    display: block;
    font-size: 12px;
}

.profile small {
    color: #999;
    font-size: 10px;
}

/* WELCOME */
.welcome {
    background: linear-gradient(110deg, #344b9c, #7950b5);
    padding: 28px 30px;
    border-radius: 18px;
    color: white;
    margin-bottom: 27px;
    position: relative;
    overflow: hidden;
}

.welcome h2 {
    font-size: 22px;
    margin-bottom: 9px;
}

.welcome p {
    font-size: 12px;
    color: #e4e0fa;
    line-height: 1.8;
}

.welcome .coffee {
    position: absolute;
    right: 45px;
    top: 15px;
    font-size: 75px;
    opacity: .8;
}

/* STATISTIK */
.section-title {
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 17px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}

.card {
    background: white;
    padding: 20px;
    border-radius: 15px;
    box-shadow: 0 4px 18px rgba(40,40,80,.04);
    border: 1px solid #f0eff8;
}

.card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.card-icon {
    width: 43px;
    height: 43px;
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 20px;
}

.purple { background: #eee9ff; }
.blue { background: #e4f0ff; }
.orange { background: #fff0df; }
.green { background: #e2f8eb; }

.card h3 {
    font-size: 11px;
    color: #9295a9;
    font-weight: 600;
    margin-top: 18px;
}

.card h1 {
    font-size: 28px;
    margin-top: 8px;
    color: #30345b;
}

.card small {
    color: #a3a5b6;
    font-size: 10px;
}

/* PANEL */
.panel {
    background: white;
    margin-top: 25px;
    padding: 23px;
    border-radius: 16px;
    box-shadow: 0 4px 18px rgba(40,40,80,.04);
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;
}

.panel-header h2 {
    font-size: 16px;
}

.panel-header p {
    color: #999;
    font-size: 11px;
    margin-top: 6px;
}

/* TABEL */
.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 580px;
}

th {
    text-align: left;
    background: #f7f6fc;
    color: #888ba0;
    font-size: 10px;
    padding: 14px 12px;
    font-weight: 700;
}

td {
    padding: 15px 12px;
    border-bottom: 1px solid #f0eff5;
    font-size: 11px;
}

td:first-child {
    font-weight: 600;
}

.badge {
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    display: inline-block;
}

.warning {
    color: #c27b13;
    background: #fff3dd;
}

.normal {
    color: #16834a;
    background: #e2f8eb;
}

.pending {
    color: #a66b00;
    background: #fff3d7;
}

.proses {
    color: #3456a5;
    background: #e5edff;
}

.selesai {
    color: #21804a;
    background: #e4f7eb;
}

.batal {
    color: #b42318;
    background: #fde8e8;
}

.empty {
    text-align: center;
    color: #999;
    padding: 28px;
}

/* RINGKASAN PESANAN */
.order-summary {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 13px;
}

.order-box {
    padding: 16px;
    background: #f8f8fc;
    border: 1px solid #efeff6;
    border-radius: 12px;
}

.order-box span {
    font-size: 11px;
    color: #85899e;
}

.order-box h2 {
    font-size: 23px;
    margin-top: 8px;
    color: #30345b;
}

/* FOOTER */
.footer {
    text-align: center;
    color: #a0a2b2;
    font-size: 10px;
    margin-top: 30px;
    padding-bottom: 15px;
}

/* RESPONSIVE */
@media(max-width: 1100px) {
    .cards {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 900px) {
    .sidebar {
        width: 210px;
    }

    .main {
        margin-left: 210px;
        padding: 25px 20px;
    }

    .order-summary {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {
    .sidebar {
        width: 70px;
        padding: 20px 8px;
    }

    .logo {
        padding: 0;
        justify-content: center;
    }

    .logo h2,
    .logo p,
    .menu-label,
    .sidebar a span:not(.nav-icon),
    .sidebar-footer {
        display: none;
    }

    .sidebar a {
        justify-content: center;
        padding: 14px 5px;
    }

    .main {
        margin-left: 70px;
        padding: 20px 12px;
    }

    .cards {
        grid-template-columns: 1fr;
    }

    .order-summary {
        grid-template-columns: 1fr 1fr;
    }

    .welcome .coffee {
        display: none;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .profile {
        width: 100%;
    }

    .panel {
        padding: 16px;
    }
}
</style>
</head>

<body>

<!-- SIDEBAR PEMILIK -->
<aside class="sidebar">

    <div class="logo">
        <div class="logo-icon">☕</div>
        <div>
            <h2>Polly Cafe</h2>
            <p>OWNER MANAGEMENT</p>
        </div>
    </div>

    <div class="menu-label">MENU PEMILIK</div>

    <a href="dashboard.php" class="active">
        <span class="nav-icon">▦</span>
        <span>Dashboard Pemilik</span>
    
    <a href="laporan.php">
         <span class="nav-icon">📊</span>
            <span>Laporan</span>
    </a>


    <div class="sidebar-footer">
        <strong>Polly Cafe</strong><br>
        Halaman pemantauan khusus Pemilik
        <br>
        <a href="logout.php" style="
            display:block;
            margin-top:10px;
            padding:9px;
            text-align:center;
            background:rgba(255,255,255,.18);
            color:white;
            border-radius:8px;
            text-decoration:none;
        ">↪ Keluar</a>
    </div>

</aside>

<!-- KONTEN UTAMA -->
<main class="main">

    <div class="topbar">
        <div>
            <h1>Dashboard Pemilik</h1>
            <p>Ringkasan informasi dan pemantauan Polly Cafe</p>
        </div>

        <div class="profile">
            <div class="profile-icon">👤</div>
            <div>
                <strong><?= htmlspecialchars($namaPemilik) ?></strong>
                <small>Pemilik Polly Cafe</small>
            </div>
        </div>
    </div>

    <!-- WELCOME -->
    <section class="welcome">
        <h2>Selamat Datang, Pemilik Polly Cafe! 👋</h2>
        <p>
            Pantau kondisi persediaan bahan baku dan aktivitas pesanan
            Polly Cafe melalui dashboard ini.
            <br>
            Seluruh informasi ditampilkan untuk kebutuhan pemantauan.
        </p>
        <div class="coffee">☕</div>
    </section>

    <!-- KARTU STATISTIK -->
    <h2 class="section-title">Ringkasan Data Polly Cafe</h2>

    <section class="cards">

        <div class="card">
            <div class="card-top">
                <div class="card-icon purple">☕</div>
                <span>📊</span>
            </div>
            <h3>Total Menu</h3>
            <h1><?= $totalMenu ?></h1>
            <small>Menu yang terdaftar</small>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon blue">📦</div>
                <span>📋</span>
            </div>
            <h3>Total Bahan Baku</h3>
            <h1><?= $totalBahan ?></h1>
            <small>Bahan yang terdaftar</small>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon orange">⚠️</div>
                <span>🔔</span>
            </div>
            <h3>Stok Menipis</h3>
            <h1><?= $stokMenipis ?></h1>
            <small>Bahan perlu diperiksa</small>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon green">🧾</div>
                <span>📈</span>
            </div>
            <h3>Total Pesanan</h3>
            <h1><?= $totalPesanan ?></h1>
            <small>Seluruh pesanan terdaftar</small>
        </div>

    </section>

    <!-- RINGKASAN STATUS PESANAN -->
    <section class="panel">

        <div class="panel-header">
            <div>
                <h2>📋 Ringkasan Status Pesanan</h2>
                <p>Pemantauan status seluruh pesanan pelanggan</p>
            </div>
        </div>

        <div class="order-summary">

            <div class="order-box">
                <span>Menunggu</span>
                <h2><?= $ringkasanStatus['PENDING'] ?></h2>
            </div>

            <div class="order-box">
                <span>Diproses</span>
                <h2><?= $ringkasanStatus['PROSES'] ?></h2>
            </div>

            <div class="order-box">
                <span>Selesai</span>
                <h2><?= $ringkasanStatus['SELESAI'] ?></h2>
            </div>

            <div class="order-box">
                <span>Dibatalkan</span>
                <h2><?= $ringkasanStatus['BATAL'] ?></h2>
            </div>

        </div>

    </section>

    <!-- TABEL STOK MENIPIS -->
    <section class="panel">

        <div class="panel-header">
            <div>
                <h2>⚠️ Bahan Baku yang Perlu Diperhatikan</h2>
                <p>Daftar bahan baku dengan stok sama dengan atau di bawah batas minimum</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>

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

                <?php if (!empty($bahanMenipis)): ?>

                    <?php foreach ($bahanMenipis as $i => $item): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>

                        <td>
                            <?= htmlspecialchars($item['nama']) ?>
                        </td>

                        <td>
                            <strong><?= htmlspecialchars($item['stok']) ?></strong>
                        </td>

                        <td>
                            <?= htmlspecialchars($item['satuan']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($item['stok_minimum']) ?>
                        </td>

                        <td>
                            <span class="badge warning">⚠ Stok Menipis</span>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            ✓ Semua stok bahan baku berada di atas batas minimum.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>
        </div>

    </section>

    <!-- PESANAN TERBARU -->
    <section class="panel">

        <div class="panel-header">
            <div>
                <h2>🧾 Lima Pesanan Terbaru</h2>
                <p>Informasi pesanan pelanggan Polly Cafe</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>

                <thead>
                    <tr>
                        <th>NO</th>
                        <th>NOMOR PESANAN</th>
                        <th>MEJA</th>
                        <th>TANGGAL</th>
                        <th>TOTAL</th>
                        <th>STATUS</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!empty($pesananTerbaru)): ?>

                    <?php foreach ($pesananTerbaru as $i => $pesanan): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>

                        <td>
                            <?= htmlspecialchars($pesanan['nomor_pesanan']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($pesanan['nomor_meja'] ?? '-') ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                date('d/m/Y H:i', strtotime($pesanan['created_at']))
                            ) ?>
                        </td>

                        <td>
                            <?= rupiahOwner($pesanan['total_harga']) ?>
                        </td>

                        <td>
                            <span class="badge <?= kelasStatusOwner($pesanan['status']) ?>">
                                <?= htmlspecialchars(statusOwner($pesanan['status'])) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            Belum ada pesanan pelanggan.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>
        </div>

    </section>

    <div class="footer">
        © <?= date('Y') ?> Polly Cafe |
        Dashboard Pemantauan Pemilik
    </div>

</main>

</body>
</html>
