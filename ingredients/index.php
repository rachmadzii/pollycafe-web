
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
$stmt = $pdo->query("SELECT * FROM ingredients ORDER BY id DESC");
$bahan = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Format angka stok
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

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<style>
:root {
    --teal: #073F40;
    --teal-light: #145957;
    --gold: #C5A365;
    --ivory: #F5F2EA;
    --white: #FFFFFF;
    --charcoal: #242B29;
    --muted: #858B82;
    --border: #EAE6DC;
    --green: #347A59;
    --red: #B94B45;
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
    min-height: 100vh;
}

/* SIDEBAR */
.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 250px;
    height: 100vh;
    background: var(--teal);
    padding: 28px 18px;
    color: white;
    z-index: 10;
    display: flex;
    flex-direction: column;
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 5px 9px 30px;
    border-bottom: 1px solid rgba(255,255,255,.13);
    margin-bottom: 30px;
}

.logo-icon {
    width: 45px;
    height: 45px;
    border-radius: 13px;
    background: var(--gold);
    color: var(--teal);
    display: grid;
    place-items: center;
    font-size: 23px;
}

.logo h2 {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    letter-spacing: .3px;
}

.logo p {
    font-size: 9px;
    color: #D5C49F;
    letter-spacing: 1.5px;
    margin-top: 4px;
}

.menu-label {
    font-size: 10px;
    color: #A9C0B8;
    font-weight: 700;
    letter-spacing: 1.5px;
    padding: 0 12px;
    margin-bottom: 13px;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 14px;
    margin-bottom: 8px;
    text-decoration: none;
    color: #DCE8E3;
    font-size: 12px;
    border-radius: 10px;
    transition: .25s;
}

.sidebar a:hover,
.sidebar a.active {
    background: rgba(255,255,255,.13);
    color: white;
}

.sidebar a.active {
    border-left: 3px solid var(--gold);
}

.nav-icon {
    width: 24px;
    text-align: center;
    font-size: 18px;
}

.sidebar-footer {
    margin-top: auto;
    padding: 15px;
    background: rgba(255,255,255,.08);
    border: 1px solid rgba(255,255,255,.1);
    border-radius: 12px;
    font-size: 10px;
    line-height: 1.8;
    color: #DCE8E3;
}

/* MAIN */
.main {
    margin-left: 250px;
    padding: 35px 38px;
    max-width: 1700px;
}

/* HEADER */
.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
}

.header h1 {
    font-family: 'Playfair Display', serif;
    font-size: 29px;
    color: var(--teal);
}

.header p {
    font-size: 12px;
    color: var(--muted);
    margin-top: 7px;
}

.admin {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 16px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 12px;
}

.admin-icon {
    width: 39px;
    height: 39px;
    display: grid;
    place-items: center;
    background: var(--ivory);
    color: var(--teal);
    border-radius: 10px;
    font-size: 18px;
}

.admin strong {
    display: block;
    font-size: 11px;
    color: var(--teal);
}

.admin small {
    font-size: 10px;
    color: var(--muted);
}

/* BANNER */
.banner {
    background: linear-gradient(110deg, #073F40, #145957);
    border-radius: 17px;
    padding: 30px 32px;
    color: white;
    position: relative;
    overflow: hidden;
    margin-bottom: 25px;
    box-shadow: 0 8px 22px rgba(7,63,64,.12);
}

.banner h2 {
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    margin-bottom: 10px;
}

.banner p {
    color: #D7E5DF;
    font-size: 12px;
    line-height: 1.9;
    max-width: 570px;
}

.banner .coffee {
    position: absolute;
    right: 55px;
    top: 4px;
    font-size: 85px;
    opacity: .22;
}

/* STATISTIK */
.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 14px;
    border: 1px solid var(--border);
    box-shadow: 0 4px 15px rgba(36,43,41,.025);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-card .icon {
    width: 44px;
    height: 44px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    font-size: 20px;
}

.stat-card h3 {
    font-size: 11px;
    color: var(--muted);
    font-weight: 600;
    margin-top: 16px;
}

.stat-card h2 {
    font-size: 29px;
    color: var(--teal);
    margin-top: 6px;
}

.purple {
    background: #E8F0ED;
    color: var(--teal);
}

.green {
    background: #E8F3EA;
    color: var(--green);
}

.orange {
    background: #F8EFE0;
    color: #A87932;
}

/* CONTENT */
.content-grid {
    display: grid;
    grid-template-columns: 340px minmax(0, 1fr);
    gap: 22px;
    align-items: start;
}

.panel {
    background: white;
    padding: 24px;
    border-radius: 15px;
    border: 1px solid var(--border);
    box-shadow: 0 4px 15px rgba(36,43,41,.025);
    min-width: 0;
}

.panel-title {
    font-family: 'Playfair Display', serif;
    font-size: 19px;
    color: var(--teal);
    margin-bottom: 7px;
}

.panel-subtitle {
    color: var(--muted);
    font-size: 11px;
    line-height: 1.7;
    margin-bottom: 23px;
}

/* FORM */
.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    color: var(--charcoal);
    margin-bottom: 8px;
}

.form-group input {
    width: 100%;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: #FCFBF8;
    font-family: inherit;
    font-size: 12px;
    outline: none;
    transition: .25s;
}

.form-group input:focus {
    border-color: var(--gold);
    background: white;
    box-shadow: 0 0 0 3px rgba(197,163,101,.13);
}

.btn-save {
    width: 100%;
    border: none;
    padding: 14px;
    border-radius: 9px;
    color: white;
    font-family: inherit;
    font-weight: 700;
    font-size: 12px;
    cursor: pointer;
    background: var(--teal);
    transition: .25s;
}

.btn-save:hover {
    background: var(--teal-light);
    transform: translateY(-2px);
    box-shadow: 0 5px 13px rgba(7,63,64,.15);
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
    width: 190px;
    padding: 11px 13px;
    border: 1px solid var(--border);
    border-radius: 9px;
    outline: none;
    font-family: inherit;
    font-size: 11px;
    background: #FCFBF8;
}

.search:focus {
    border-color: var(--gold);
}

.table-wrap {
    overflow-x: auto;
    width: 100%;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 680px;
}

th {
    background: #F4F2EA;
    color: #66716A;
    font-size: 10px;
    font-weight: 700;
    text-align: left;
    padding: 14px 12px;
    white-space: nowrap;
}

td {
    padding: 15px 12px;
    font-size: 11px;
    border-bottom: 1px solid #F0EEE7;
    white-space: nowrap;
}

tbody tr:hover {
    background: #FCFBF7;
}

td:first-child {
    font-weight: 700;
    color: var(--muted);
}

.item-name {
    font-weight: 700;
    color: var(--teal);
}

.badge {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 700;
}

.warning {
    color: #A87932;
    background: #F8EFE0;
}

.normal {
    color: var(--green);
    background: #E8F3EA;
}

.btn-add {
    display: inline-block;
    border: none;
    background: var(--teal);
    color: white;
    padding: 8px 11px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s;
}

.btn-add:hover {
    background: var(--gold);
    color: var(--teal);
}

.stock-form {
    display: flex;
    gap: 5px;
}

.stock-form input {
    width: 75px;
    min-width: 0;
    padding: 8px;
    border: 1px solid var(--border);
    border-radius: 7px;
    font-family: inherit;
    font-size: 10px;
}

.stock-form input:focus {
    outline: 1px solid var(--gold);
}

.btn-delete {
    display: inline-block;
    text-decoration: none;
    color: var(--red);
    background: #FBEDEC;
    padding: 8px 10px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 700;
    transition: .2s;
}

.btn-delete:hover {
    background: var(--red);
    color: white;
}

/* NOTIFIKASI */
.alert {
    padding: 13px 16px;
    margin-bottom: 20px;
    border-radius: 9px;
    font-size: 11px;
    background: #E8F3EA;
    color: var(--green);
    font-weight: 600;
    border: 1px solid #D4E9D8;
}

.alert.error {
    background: #FBEDEC;
    color: var(--red);
    border-color: #F2D6D4;
}

.empty {
    text-align: center;
    padding: 35px;
    color: var(--muted);
}

.footer {
    text-align: center;
    color: var(--muted);
    font-size: 10px;
    margin-top: 28px;
    padding: 15px;
}

/* RESPONSIVE */
@media(max-width: 1200px) {
    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 850px) {
    .sidebar {
        width: 210px;
    }

    .main {
        margin-left: 210px;
        padding: 25px 20px;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {
    .sidebar {
        width: 65px;
        padding: 18px 7px;
    }

    .logo {
        justify-content: center;
        padding: 0 0 22px;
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
        margin-left: 65px;
        padding: 20px 12px;
    }

    .header {
        align-items: flex-start;
        flex-direction: column;
    }

    .header h1 {
        font-size: 23px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .banner {
        padding: 23px 20px;
    }

    .banner h2 {
        font-size: 19px;
    }

    .banner .coffee {
        display: none;
    }

    .panel {
        padding: 17px;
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
            <p>Kelola dan pantau persediaan bahan baku Polly Cafe.</p>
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
        <h2>Persediaan Polly Cafe</h2>
        <p>
            Pantau ketersediaan bahan baku dan pastikan kebutuhan
            operasional cafe tetap terpenuhi. Kelola persediaan
            dengan lebih mudah melalui sistem ini.
        </p>
        <div class="coffee">🫘</div>
    </section>

    <!-- NOTIFIKASI -->
    <?php if ($pesan !== ""): ?>
        <div class="alert <?= $jenisPesan === 'error' ? 'error' : '' ?>">
            <?= htmlspecialchars($pesan) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <section class="stats">

        <div class="stat-card">
            <div class="stat-top">
                <div class="icon purple">📦</div>
            </div>
            <h3>Total Bahan Baku</h3>
            <h2><?= $totalBahan ?></h2>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="icon green">✓</div>
            </div>
            <h3>Stok Aman</h3>
            <h2><?= $stokAman ?></h2>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="icon orange">⚠</div>
            </div>
            <h3>Stok Menipis</h3>
            <h2><?= $stokMenipis ?></h2>
        </div>

    </section>

    <!-- FORM DAN TABEL -->
    <section class="content-grid">

        <!-- FORM TAMBAH -->
        <div class="panel">

            <h2 class="panel-title">Tambah Bahan Baku</h2>
            <p class="panel-subtitle">
                Masukkan informasi bahan baku baru ke dalam persediaan.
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
                        min="0"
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
                        min="0"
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
                                    <span class="badge warning">⚠ Menipis</span>
                                <?php else: ?>
                                    <span class="badge normal">✓ Aman</span>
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
                                        min="0.01"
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
