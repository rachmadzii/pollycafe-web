
<?php
require_once "../config/database.php";

$pesan = "";
$jenisPesan = "success";

// Tambah bahan baku
if (isset($_POST['tambah'])) {
    $nama = trim($_POST['nama']);
    $stok = (float) $_POST['stok'];
    $satuan = trim($_POST['satuan']);
    $minimum = (float) $_POST['stok_minimum'];

    if ($nama !== "" && $satuan !== "" && $stok >= 0 && $minimum >= 0) {
        $stmt = $pdo->prepare(
            "INSERT INTO ingredients (nama, stok, satuan, stok_minimum)
             VALUES (?, ?, ?, ?)"
        );

        $stmt->execute([$nama, $stok, $satuan, $minimum]);

        header("Location: index.php?status=berhasil");
        exit;
    } else {
        $pesan = "Mohon isi data bahan baku dengan benar.";
        $jenisPesan = "error";
    }
}

// Tambah stok
if (isset($_POST['tambah_stok'])) {
    $id = (int) $_POST['id'];
    $jumlah = (float) $_POST['jumlah'];

    if ($jumlah > 0) {
        $stmt = $pdo->prepare(
            "UPDATE ingredients SET stok = stok + ? WHERE id = ?"
        );

        $stmt->execute([$jumlah, $id]);

        header("Location: index.php?status=stok");
        exit;
    }
}

// Hapus bahan baku
if (isset($_GET['hapus'])) {
    $id = (int) $_GET['hapus'];

    try {
        $stmt = $pdo->prepare(
            "DELETE FROM ingredients WHERE id = ?"
        );

        $stmt->execute([$id]);

        header("Location: index.php?status=terhapus");
        exit;

    } catch (PDOException $e) {
        $pesan = "Bahan tidak dapat dihapus karena sudah digunakan dalam resep atau transaksi.";
        $jenisPesan = "error";
    }
}

// Notifikasi
if (isset($_GET['status'])) {
    if ($_GET['status'] === 'berhasil') {
        $pesan = "Bahan baku berhasil ditambahkan!";
    } elseif ($_GET['status'] === 'stok') {
        $pesan = "Jumlah stok berhasil diperbarui!";
    } elseif ($_GET['status'] === 'terhapus') {
        $pesan = "Bahan baku berhasil dihapus!";
    }
}

// Ambil data bahan baku
$stmt = $pdo->query(
    "SELECT * FROM ingredients ORDER BY id DESC"
);


$bahan = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fungsi menghilangkan angka nol di belakang desimal
function formatStok($angka) {
    $angka = (string) $angka;

    if (strpos($angka, '.') !== false) {
        $angka = rtrim(rtrim($angka, '0'), '.');
    }

    return $angka === '' || $angka === '-0' ? '0' : $angka;
}


// Statistik
$totalBahan = count($bahan);
$stokMenipis = 0;

foreach ($bahan as $item) {
    if ($item['stok'] <= $item['stok_minimum']) {
        $stokMenipis++;
    }
}

$stokAman = $totalBahan - $stokMenipis;
?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manajemen Bahan Baku | Polly Cafe</title>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', sans-serif;
    min-height: 100vh;
    color: #302b3c;

    background:
        radial-gradient(circle at 85% 10%, rgba(132,103,183,.16), transparent 28%),
        radial-gradient(circle at 10% 90%, rgba(190,153,113,.15), transparent 30%),
        linear-gradient(135deg, #f5f1ed, #f0eff8);
}

/* ORNAMEN BACKGROUND */

.background-decoration {
    position: fixed;
    right: -65px;
    top: 100px;
    font-size: 250px;
    opacity: .045;
    pointer-events: none;
    transform: rotate(-15deg);
}

/* SIDEBAR */

.sidebar {
    position: fixed;
    width: 245px;
    height: 100vh;
    padding: 30px 18px;
    background: linear-gradient(160deg, #293b83, #6745a5);
    color: white;
    z-index: 10;
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 8px;
    margin-bottom: 45px;
}

.logo-icon {
    width: 45px;
    height: 45px;
    background: rgba(255,255,255,.18);
    border-radius: 14px;
    display: grid;
    place-items: center;
    font-size: 23px;
}

.logo h2 {
    font-size: 19px;
    font-weight: 800;
}

.logo p {
    font-size: 9px;
    color: #d9d5f5;
    margin-top: 4px;
    letter-spacing: 1px;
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
    gap: 12px;
    padding: 14px;
    margin-bottom: 9px;
    color: #e7e5fa;
    text-decoration: none;
    border-radius: 11px;
    font-size: 12px;
    transition: .3s;
}

.sidebar a:hover,
.sidebar a.active {
    background: rgba(255,255,255,.18);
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
    bottom: 25px;
    left: 23px;
    right: 23px;
    padding: 14px;
    background: rgba(255,255,255,.12);
    border-radius: 12px;
    font-size: 10px;
    line-height: 1.7;
    color: #e8e4ff;
}

/* MAIN */

.main {
    margin-left: 245px;
    padding: 35px;
}

/* HEADER */

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 28px;
}

.header h1 {
    font-size: 25px;
    font-weight: 800;
    color: #302b48;
}

.header p {
    color: #89879a;
    font-size: 12px;
    margin-top: 7px;
}

.admin {
    display: flex;
    align-items: center;
    gap: 10px;
    background: white;
    padding: 10px 15px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(40,40,80,.05);
}

.admin-icon {
    width: 38px;
    height: 38px;
    background: #eee9ff;
    border-radius: 12px;
    display: grid;
    place-items: center;
}

.admin strong {
    font-size: 11px;
    display: block;
}

.admin small {
    font-size: 9px;
    color: #999;
}

/* BANNER */

.banner {
    background: linear-gradient(110deg, #344b9c, #7651ac);
    border-radius: 18px;
    padding: 27px 30px;
    color: white;
    position: relative;
    overflow: hidden;
    margin-bottom: 25px;
    box-shadow: 0 8px 22px rgba(70,57,130,.15);
}

.banner h2 {
    font-size: 20px;
    margin-bottom: 9px;
}

.banner p {
    font-size: 11px;
    line-height: 1.8;
    color: #e5e0fa;
}

.banner .coffee {
    position: absolute;
    right: 45px;
    top: 8px;
    font-size: 75px;
    opacity: .8;
}

/* STATISTIK */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 17px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 15px;
    box-shadow: 0 4px 18px rgba(40,40,80,.04);
}

.stat-card .icon {
    width: 43px;
    height: 43px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    font-size: 20px;
}

.stat-card h3 {
    font-size: 11px;
    color: #9295a9;
    margin-top: 15px;
}

.stat-card h2 {
    font-size: 27px;
    color: #30345b;
    margin-top: 6px;
}

.purple {
    background: #eee9ff;
}

.green {
    background: #e2f8eb;
}

.orange {
    background: #fff0df;
}

/* CONTENT */

.content-grid {
    display: grid;
    grid-template-columns: 350px 1fr;
    gap: 22px;
    align-items: start;
}

.panel {
    background: rgba(255,255,255,.95);
    padding: 24px;
    border-radius: 17px;
    box-shadow: 0 5px 20px rgba(45,40,75,.06);
    border: 1px solid rgba(255,255,255,.8);
}

.panel-title {
    font-size: 15px;
    font-weight: 700;
    color: #37314e;
    margin-bottom: 7px;
}

.panel-subtitle {
    color: #9995a7;
    font-size: 10px;
    margin-bottom: 23px;
}

/* FORM */

.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: #55516a;
    margin-bottom: 8px;
}

.form-group input {
    width: 100%;
    padding: 13px;
    border: 1px solid #e9e6f0;
    border-radius: 10px;
    background: #faf9fc;
    font-family: inherit;
    font-size: 11px;
    outline: none;
    transition: .3s;
}

.form-group input:focus {
    border-color: #7651ac;
    background: white;
    box-shadow: 0 0 0 3px rgba(118,81,172,.08);
}

.btn-save {
    width: 100%;
    border: none;
    padding: 14px;
    border-radius: 10px;
    color: white;
    font-weight: 700;
    font-size: 12px;
    cursor: pointer;
    background: linear-gradient(100deg, #344b9c, #7651ac);
    transition: .3s;
}

.btn-save:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 15px rgba(80,65,150,.22);
}

/* TABEL */

.table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.search {
    width: 180px;
    padding: 11px 13px;
    border: 1px solid #e9e6f0;
    border-radius: 9px;
    outline: none;
    font-size: 10px;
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
    background: #f5f3fa;
    color: #88849b;
    font-size: 10px;
    text-align: left;
    padding: 14px 12px;
}

td {
    padding: 15px 12px;
    font-size: 11px;
    border-bottom: 1px solid #f0eef4;
}

td:first-child {
    font-weight: 700;
    color: #77718b;
}

.item-name {
    font-weight: 700;
    color: #39334e;
}

.badge {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 700;
}

.warning {
    color: #bd7614;
    background: #fff0d7;
}

.normal {
    color: #16834a;
    background: #e2f8eb;
}

.btn-add {
    display: inline-block;
    border: none;
    background: #eee9ff;
    color: #6544a0;
    padding: 8px 10px;
    border-radius: 8px;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
}

.btn-add:hover {
    background: #6544a0;
    color: white;
}

.stock-form {
    display: flex;
    gap: 5px;
}

.stock-form input {
    width: 75px;
    min-width: 0;
    padding: 8px;
    border: 1px solid #e9e6f0;
    border-radius: 7px;
    font-size: 10px;
}

.btn-delete {
    display: inline-block;
    text-decoration: none;
    color: #d34b5a;
    background: #fff0f1;
    padding: 8px 10px;
    border-radius: 8px;
    font-size: 10px;
    font-weight: 700;
}

.btn-delete:hover {
    background: #d34b5a;
    color: white;
}

/* NOTIFIKASI */

.alert {
    padding: 13px 15px;
    margin-bottom: 20px;
    border-radius: 10px;
    font-size: 11px;
    background: #e5f8ed;
    color: #16834a;
    font-weight: 600;
}

.alert.error {
    background: #fff0f0;
    color: #c43e4b;
}

.empty {
    text-align: center;
    padding: 30px;
    color: #999;
}

.footer {
    text-align: center;
    color: #aaa6b4;
    font-size: 10px;
    margin-top: 28px;
}

/* RESPONSIVE */

@media(max-width: 1100px) {
    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 700px) {
    .stats {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 600px) {
    .sidebar {
        width: 70px;
        padding: 20px 8px;
    }

    .logo {
        justify-content: center;
        padding: 0;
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

    .header {
        align-items: flex-start;
    }

    .admin {
        padding: 8px;
    }

    .banner .coffee {
        display: none;
    }

    .table-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .search {
        width: 100%;
    }
}

</style>
</head>

<body>

<div class="background-decoration">☕</div>

<!-- SIDEBAR -->
<aside class="sidebar">

    <div class="logo">
        <div class="logo-icon">☕</div>
        <div>
            <h2>Polly Cafe</h2>
            <p>MANAGEMENT SYSTEM</p>
        </div>
    </div>

    <div class="menu-label">MENU UTAMA</div>

    <a href="../index.php">
        <span class="nav-icon">▦</span>
        <span>Dashboard</span>
    </a>

    <a href="../menu/index.php">
        <span class="nav-icon">☕</span>
        <span>Manajemen Menu</span>
    </a>

    <a href="index.php" class="active">
        <span class="nav-icon">📦</span>
        <span>Manajemen Bahan Baku</span>
    </a>

    <div class="sidebar-footer">
        <strong>Polly Cafe</strong><br>
        Sistem Informasi Manajemen Stok Bahan Baku
    </div>

</aside>

<!-- MAIN -->
<main class="main">

    <header class="header">
        <div>
            <h1>Manajemen Bahan Baku</h1>
            <p>Kelola dan pantau persediaan bahan baku Polly Cafe</p>
        </div>

        <div class="admin">
            <div class="admin-icon">👤</div>
            <div>
                <strong>Administrator</strong>
                <small>Admin Polly Cafe</small>
            </div>
        </div>
    </header>

    <!-- BANNER -->
    <section class="banner">
        <h2>Persediaan Polly Cafe ☕</h2>
        <p>
            Pantau ketersediaan bahan baku dan pastikan kebutuhan operasional cafe tetap terpenuhi.
            <br>
            Kelola stok masuk dengan lebih mudah melalui sistem ini.
        </p>
        <div class="coffee">🫘</div>
    </section>

    <?php if ($pesan !== ""): ?>
        <div class="alert <?= $jenisPesan === 'error' ? 'error' : '' ?>">
            <?= htmlspecialchars($pesan) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <section class="stats">

        <div class="stat-card">
            <div class="icon purple">📦</div>
            <h3>Total Bahan Baku</h3>
            <h2><?= $totalBahan ?></h2>
        </div>

        <div class="stat-card">
            <div class="icon green">✓</div>
            <h3>Stok Aman</h3>
            <h2><?= $stokAman ?></h2>
        </div>

        <div class="stat-card">
            <div class="icon orange">⚠️</div>
            <h3>Stok Menipis</h3>
            <h2><?= $stokMenipis ?></h2>
        </div>

    </section>

    <!-- FORM DAN TABEL -->
    <section class="content-grid">

        <!-- FORM TAMBAH -->
        <div class="panel">

            <h2 class="panel-title">✦ Tambah Bahan Baku</h2>

            <p class="panel-subtitle">
                Masukkan informasi bahan baku baru.
            </p>

            <form method="POST">

                <div class="form-group">
                    <label>Nama Bahan Baku</label>
                    <input
                        type="text"
                        name="nama"
                        placeholder="Contoh: Kopi Arabika"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Jumlah Stok</label>
                    <input
                        type="number"
                        name="stok"
                        step="1"
                        
                        placeholder="Contoh: 10"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Satuan</label>
                    <input
                        type="text"
                        name="satuan"
                        placeholder="Contoh: kg / liter / pcs"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Stok Minimum</label>
                    <input
                        type="number"
                        name="stok_minimum"
                        step="1"
                      
                        placeholder="Contoh: 2"
                        required
                    >
                </div>

                <button type="submit" name="tambah" class="btn-save">
                    + Simpan Bahan Baku
                </button>

            </form>

        </div>

        <!-- DAFTAR BAHAN -->
        <div class="panel">

            <div class="table-header">
                <div>
                    <h2 class="panel-title">Daftar Persediaan</h2>
                    <p class="panel-subtitle">
                        Pantau stok seluruh bahan baku Polly Cafe.
                    </p>
                </div>

                <input
                    type="text"
                    id="searchBahan"
                    class="search"
                    placeholder="🔍 Cari bahan..."
                >
            </div>

            <div class="table-wrap">

                <table id="stockTable">

                    <thead>
                        <tr>
                            <th>NO</th>
                            <th>NAMA BAHAN</th>
                            <th>STOK</th>
                            <th>SATUAN</th>
                            <th>MINIMUM</th>
                            <th>STATUS</th>
                            <th>TAMBAH STOK</th>
                            <th>AKSI</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($bahan) > 0): ?>

                        <?php foreach ($bahan as $i => $item): ?>

                        <tr>

                            <td><?= $i + 1 ?></td>

                            <td>
                                <span class="item-name">
                                    <?= htmlspecialchars($item['nama']) ?>
                                </span>
                            </td>

                            <td>
                                <strong>
                                    <?= htmlspecialchars(formatStok($item['stok'])) ?>
                                 </strong>
                            </td>

                            <td>
                                <?= htmlspecialchars($item['satuan']) ?>
                            </td>

                           <td>
                              <?= htmlspecialchars(formatStok($item['stok_minimum'])) ?>
                            </td>

                            <td>
                                <?php if ($item['stok'] <= $item['stok_minimum']): ?>

                                    <span class="badge warning">
                                        ⚠ Menipis
                                    </span>

                                <?php else: ?>

                                    <span class="badge normal">
                                        ✓ Aman
                                    </span>

                                <?php endif; ?>
                            </td>

                            <td>
                                <form method="POST" class="stock-form">

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= $item['id'] ?>"
                                    >

                                    <input
                                        type="number"
                                        name="jumlah"
                                        step="1"
                                        
                                        placeholder="Jumlah"
                                        required
                                    >

                                    <button
                                        type="submit"
                                        name="tambah_stok"
                                        class="btn-add"
                                    >
                                        +
                                    </button>

                                </form>
                            </td>

                            <td>
                                <a
                                    href="?hapus=<?= $item['id'] ?>"
                                    class="btn-delete"
                                    onclick="return confirm('Yakin ingin menghapus bahan ini?')"
                                >
                                    Hapus
                                </a>
                            </td>

                        </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty">
                                Belum ada data bahan baku.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </section>

    <footer class="footer">
        © <?= date('Y') ?> Polly Cafe | Management System
    </footer>

</main>

<script>

// Pencarian bahan baku
document.getElementById("searchBahan").addEventListener("keyup", function() {

    let keyword = this.value.toLowerCase();

    let rows = document.querySelectorAll("#stockTable tbody tr");

    rows.forEach(function(row) {
        row.style.display =
            row.textContent.toLowerCase().includes(keyword) ? "" : "none";
    });

});

</script>

</body>
</html>
