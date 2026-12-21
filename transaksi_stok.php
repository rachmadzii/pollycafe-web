
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

if (!isset($jenisTransaksi) || !in_array($jenisTransaksi, ['MASUK', 'KELUAR'], true)) {
    exit("Jenis transaksi tidak valid.");
}

$isMasuk = $jenisTransaksi === 'MASUK';
$judul = $isMasuk ? 'Barang Masuk' : 'Barang Keluar';
$deskripsi = $isMasuk
    ? 'Catat penambahan persediaan bahan baku Polly Cafe.'
    : 'Catat pengeluaran persediaan bahan baku Polly Cafe.';

$pesan = '';
$tipePesan = '';

if (empty($_SESSION['csrf_stok'])) {
    $_SESSION['csrf_stok'] = bin2hex(random_bytes(32));
}

// Cari ID admin pada tabel users.
$stmtUser = $pdo->query("
    SELECT id FROM users
    WHERE role = 'ADMIN'
    ORDER BY id ASC LIMIT 1
");

$userId = $stmtUser->fetchColumn();

if (!$userId) {
    exit("Admin belum ditemukan pada tabel users.");
}

// PROSES SIMPAN TRANSAKSI
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals($_SESSION['csrf_stok'], $_POST['csrf_token'])
        ) {
            throw new Exception("Permintaan tidak valid. Silakan muat ulang halaman.");
        }

        $ingredientId = (int)($_POST['ingredient_id'] ?? 0);
        $jumlah = filter_var($_POST['jumlah'] ?? null, FILTER_VALIDATE_FLOAT);
        $keterangan = trim($_POST['keterangan'] ?? '');

        if ($ingredientId <= 0) {
            throw new Exception("Pilih bahan baku terlebih dahulu.");
        }

        if ($jumlah === false || $jumlah <= 0) {
            throw new Exception("Jumlah transaksi harus lebih dari 0.");
        }

        if (strlen($keterangan) > 255) {
            throw new Exception("Keterangan maksimal 255 karakter.");
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT id, nama, stok, satuan
            FROM ingredients
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->execute([$ingredientId]);
        $bahan = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$bahan) {
            throw new Exception("Bahan baku tidak ditemukan.");
        }

        $stokSekarang = (float)$bahan['stok'];

        if (!$isMasuk && $jumlah > $stokSekarang) {
            throw new Exception(
                "Stok tidak mencukupi. Stok tersedia: " .
                $stokSekarang . " " . $bahan['satuan']
            );
        }

        if ($isMasuk) {
            $update = $pdo->prepare("
                UPDATE ingredients SET stok = stok + ? WHERE id = ?
            ");
        } else {
            $update = $pdo->prepare("
                UPDATE ingredients SET stok = stok - ? WHERE id = ?
            ");
        }

        $update->execute([$jumlah, $ingredientId]);

        $insert = $pdo->prepare("
            INSERT INTO stock_transactions
            (ingredient_id, order_id, user_id, jenis, jumlah, keterangan)
            VALUES (?, NULL, ?, ?, ?, ?)
        ");

        $insert->execute([
            $ingredientId,
            $userId,
            $jenisTransaksi,
            $jumlah,
            $keterangan !== '' ? $keterangan : null
        ]);

        $pdo->commit();

        $_SESSION['csrf_stok'] = bin2hex(random_bytes(32));

        $_SESSION['pesan_stok'] = [
            'tipe' => 'success',
            'teks' => $judul . " berhasil disimpan. Stok " .
                      $bahan['nama'] . " berhasil diperbarui."
        ];

        header("Location: " . ($isMasuk
            ? "barang_masuk/index.php"
            : "barang_keluar/index.php"
        ));
        exit;

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $pesan = $e->getMessage();
        $tipePesan = 'error';
    }
}

// NOTIFIKASI
if (isset($_SESSION['pesan_stok'])) {
    $pesan = $_SESSION['pesan_stok']['teks'];
    $tipePesan = $_SESSION['pesan_stok']['tipe'];
    unset($_SESSION['pesan_stok']);
}

// DATA BAHAN BAKU
$bahanBaku = $pdo->query("
    SELECT id, nama, stok, satuan, stok_minimum
    FROM ingredients
    ORDER BY nama ASC
")->fetchAll(PDO::FETCH_ASSOC);

// RIWAYAT TRANSAKSI
$stmtRiwayat = $pdo->prepare("
    SELECT
        st.id,
        st.jenis,
        st.jumlah,
        st.keterangan,
        st.created_at,
        i.nama,
        i.satuan
    FROM stock_transactions st
    INNER JOIN ingredients i ON st.ingredient_id = i.id
    WHERE st.jenis = ?
    ORDER BY st.created_at DESC, st.id DESC
    LIMIT 100
");

$stmtRiwayat->execute([$jenisTransaksi]);
$riwayat = $stmtRiwayat->fetchAll(PDO::FETCH_ASSOC);

// TOTAL TRANSAKSI HARI INI
$stmtTotal = $pdo->prepare("
    SELECT COALESCE(SUM(jumlah), 0)
    FROM stock_transactions
    WHERE jenis = ? AND DATE(created_at) = CURDATE()
");

$stmtTotal->execute([$jenisTransaksi]);
$totalHariIni = (float)$stmtTotal->fetchColumn();

// JUMLAH RIWAYAT
$stmtJumlah = $pdo->prepare("
    SELECT COUNT(*)
    FROM stock_transactions
    WHERE jenis = ?
");

$stmtJumlah->execute([$jenisTransaksi]);
$totalTransaksi = (int)$stmtJumlah->fetchColumn();

function stokFormat($angka) {
    return rtrim(rtrim(number_format((float)$angka, 3, ',', '.'), '0'), ',');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($judul) ?> | Polly Cafe</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<style>
:root {
    --teal: #073F40;
    --teal-light: #145957;
    --gold: #C5A365;
    --charcoal: #242B29;
    --ivory: #F5F2EA;
    --white: #FFFFFF;
    --muted: #858B82;
    --border: #EAE6DC;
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

/* SIDEBAR */
.sidebar {
    width: 258px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: var(--teal);
    padding: 28px 18px;
    color: white;
    z-index: 10;
    display: flex;
    flex-direction: column;
    box-shadow: 5px 0 24px rgba(7,63,64,.08);
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 10px;
    margin-bottom: 42px;
}

.logo-icon {
    width: 44px;
    height: 44px;
    border-radius: 14px;
    background: rgba(197,163,101,.18);
    border: 1px solid rgba(197,163,101,.4);
    display: grid;
    place-items: center;
    font-size: 22px;
}

.logo h2 {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
}

.logo p {
    font-size: 9px;
    color: #D6C9AA;
    margin-top: 4px;
    letter-spacing: 1.5px;
}

.menu-label {
    font-size: 10px;
    font-weight: 700;
    color: #B9C9C3;
    letter-spacing: 1.7px;
    padding: 0 12px;
    margin-bottom: 13px;
}

.sidebar nav {
    flex: 1;
    overflow-y: auto;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 14px;
    margin-bottom: 7px;
    color: #E0E9E5;
    text-decoration: none;
    border-radius: 10px;
    font-size: 12px;
    transition: .2s;
}

.sidebar a:hover,
.sidebar a.active {
    background: rgba(197,163,101,.14);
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

.sidebar-footer {
    background: rgba(255,255,255,.08);
    border: 1px solid rgba(255,255,255,.1);
    padding: 14px;
    border-radius: 12px;
    font-size: 11px;
    line-height: 1.7;
    color: #E1E9E5;
}

.logout {
    display: block;
    text-align: center;
    margin-top: 12px;
    padding: 9px;
    color: white;
    background: rgba(197,163,101,.2);
    border-radius: 8px;
    text-decoration: none;
}

/* KONTEN */
.main {
    margin-left: 258px;
    padding: 32px 36px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    margin-bottom: 28px;
}

.topbar h1 {
    font-family: 'Playfair Display', serif;
    font-size: 29px;
    color: var(--teal);
}

.topbar p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 7px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 11px;
    background: white;
    border: 1px solid var(--border);
    padding: 10px 15px;
    border-radius: 13px;
}

.profile-icon {
    width: 38px;
    height: 38px;
    border-radius: 12px;
    background: #F1EBDD;
    color: var(--teal);
    display: grid;
    place-items: center;
}

.profile strong {
    font-size: 12px;
    display: block;
}

.profile small {
    color: var(--muted);
    font-size: 10px;
}

/* STATISTIK */
.cards {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 23px;
}

.card {
    position: relative;
    overflow: hidden;
    background: white;
    padding: 23px;
    border-radius: 16px;
    border: 1px solid var(--border);
    box-shadow: 0 6px 22px rgba(36,43,41,.035);
}

.card:after {
    content: '';
    position: absolute;
    right: -22px;
    top: -30px;
    width: 105px;
    height: 105px;
    border-radius: 50%;
    background: rgba(197,163,101,.12);
}

.card-title {
    font-size: 11px;
    color: var(--muted);
    font-weight: 700;
    position: relative;
    z-index: 1;
}

.card-value {
    font-family: 'Playfair Display', serif;
    font-size: 31px;
    margin-top: 10px;
    color: var(--teal);
    position: relative;
    z-index: 1;
}

.card small {
    color: var(--muted);
    font-size: 10px;
}

/* PANEL */
.content-grid {
    display: grid;
    grid-template-columns: minmax(280px, .88fr) minmax(0, 1.5fr);
    gap: 19px;
    align-items: start;
}

.panel {
    background: white;
    padding: 24px;
    border-radius: 16px;
    border: 1px solid var(--border);
    box-shadow: 0 6px 22px rgba(36,43,41,.035);
    min-width: 0;
}

.panel h2 {
    font-size: 16px;
    color: var(--teal);
    margin-bottom: 7px;
}

.panel-desc {
    font-size: 11px;
    color: var(--muted);
    margin-bottom: 20px;
    line-height: 1.7;
}

/* NOTIFIKASI */
.alert {
    padding: 13px 15px;
    border-radius: 10px;
    font-size: 11px;
    margin-bottom: 17px;
    line-height: 1.6;
}

.alert.success {
    background: #EAF4ED;
    color: #286442;
    border: 1px solid #D6E9DC;
}

.alert.error {
    background: #FBECE8;
    color: #A94436;
    border: 1px solid #F1D8D2;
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
    margin-bottom: 9px;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid var(--border);
    border-radius: 9px;
    outline: none;
    font-family: inherit;
    font-size: 12px;
    color: var(--charcoal);
    background: #FFFEFC;
    transition: .2s;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    border-color: var(--teal-light);
    box-shadow: 0 0 0 3px rgba(20,89,87,.09);
}

.form-group textarea {
    min-height: 88px;
    resize: vertical;
}

.stock-info {
    padding: 13px 14px;
    background: #F3F5EF;
    color: var(--teal);
    border: 1px solid #E5EADF;
    font-size: 11px;
    border-radius: 9px;
    margin-bottom: 17px;
    line-height: 1.7;
}

.btn {
    border: none;
    padding: 13px 16px;
    width: 100%;
    border-radius: 9px;
    background: var(--teal);
    color: white;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s;
}

.btn:hover {
    background: var(--teal-light);
    transform: translateY(-1px);
}

/* TABEL */
.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 540px;
}

th {
    background: #F5F3EC;
    color: #68716A;
    font-size: 10px;
    text-align: left;
    padding: 13px 11px;
    letter-spacing: .35px;
    white-space: nowrap;
}

td {
    font-size: 11px;
    padding: 14px 11px;
    border-bottom: 1px solid #F0EDE5;
    color: #4D5650;
    vertical-align: middle;
}

tbody tr:hover {
    background: #FCFBF7;
}

td strong {
    color: var(--charcoal);
}

.empty {
    text-align: center;
    padding: 30px;
    color: var(--muted);
}

.footer {
    text-align: center;
    color: #969B91;
    font-size: 10px;
    margin-top: 30px;
    padding-bottom: 8px;
}

/* RESPONSIVE */
@media(max-width: 1100px) {
    .content-grid {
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
        padding: 13px 5px;
    }

    .main {
        margin-left: 70px;
        padding: 20px 12px;
    }

    .topbar {
        align-items: flex-start;
        gap: 10px;
    }

    .topbar h1 {
        font-size: 22px;
    }

    .profile {
        padding: 7px;
    }

    .profile small {
        display: none;
    }

    .cards {
        grid-template-columns: 1fr 1fr;
        gap: 9px;
    }

    .card {
        padding: 15px;
    }

    .card-value {
        font-size: 23px;
    }

    .panel {
        padding: 16px;
    }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">
        <div class="logo-icon">☕</div>
        <div>
            <h2>Polly Cafe</h2>
            <p>MANAGEMENT SYSTEM</p>
        </div>
    </div>

    <nav>
        <div class="menu-label">MENU UTAMA</div>

        <a href="../index.php">
            <span class="nav-icon">▦</span>
            <span>Dashboard</span>
        </a>

        <a href="../menu/index.php">
            <span class="nav-icon">☕</span>
            <span>Manajemen Menu</span>
        </a>

        <a href="../ingredients/index.php">
            <span class="nav-icon">📦</span>
            <span>Manajemen Bahan Baku</span>
        </a>

        <a href="../barang_masuk/index.php"
           class="<?= $isMasuk ? 'active' : '' ?>">
            <span class="nav-icon">📥</span>
            <span>Barang Masuk</span>
        </a>

        <a href="../barang_keluar/index.php"
           class="<?= !$isMasuk ? 'active' : '' ?>">
            <span class="nav-icon">📤</span>
            <span>Barang Keluar</span>
        </a>

        <a href="../orders/index.php">
            <span class="nav-icon">📋</span>
            <span>Manajemen Pemesanan</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <strong>Polly Cafe</strong><br>
        Sistem Informasi Manajemen Stok Bahan Baku
        <a href="../logout.php" class="logout">↪ Logout</a>
    </div>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1><?= htmlspecialchars($judul) ?></h1>
            <p><?= htmlspecialchars($deskripsi) ?></p>
        </div>

        <div class="profile">
            <div class="profile-icon">👤</div>
            <div>
                <strong>Administrator</strong>
                <small>Admin Polly Cafe</small>
            </div>
        </div>
    </div>

    <section class="cards">
        <div class="card">
            <div class="card-title">
                Total <?= htmlspecialchars($judul) ?> Hari Ini
            </div>
            <div class="card-value"><?= stokFormat($totalHariIni) ?></div>
            <small>Jumlah satuan transaksi hari ini</small>
        </div>

        <div class="card">
            <div class="card-title">Total Riwayat Transaksi</div>
            <div class="card-value">
                <?= number_format($totalTransaksi, 0, ',', '.') ?>
            </div>
            <small>Seluruh transaksi <?= strtolower($judul) ?></small>
        </div>
    </section>

    <section class="content-grid">

        <div class="panel">
            <h2>
                <?= $isMasuk ? '＋ Tambah Barang Masuk' : '− Catat Barang Keluar' ?>
            </h2>

            <p class="panel-desc">
                Lengkapi informasi transaksi bahan baku berikut.
            </p>

            <?php if ($pesan !== ''): ?>
                <div class="alert <?= $tipePesan === 'success' ? 'success' : 'error' ?>">
                    <?= htmlspecialchars($pesan) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_stok']) ?>"
                >

                <div class="form-group">
                    <label>Pilih Bahan Baku</label>

                    <select name="ingredient_id" id="ingredientSelect" required>
                        <option value="">-- Pilih Bahan Baku --</option>

                        <?php foreach ($bahanBaku as $item): ?>
                            <option
                                value="<?= (int)$item['id'] ?>"
                                data-stok="<?= htmlspecialchars($item['stok']) ?>"
                                data-satuan="<?= htmlspecialchars($item['satuan']) ?>"
                            >
                                <?= htmlspecialchars($item['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="stock-info" id="stockInfo">
                    Pilih bahan baku untuk melihat stok saat ini.
                </div>

                <div class="form-group">
                    <label>Jumlah <?= htmlspecialchars($judul) ?></label>

                    <input
                        type="number"
                        name="jumlah"
                        step="0.001"
                        min="0.001"
                        placeholder="Masukkan jumlah"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Keterangan</label>

                    <textarea
                        name="keterangan"
                        maxlength="255"
                        placeholder="<?= $isMasuk
                            ? 'Contoh: Pembelian bahan baku dari supplier'
                            : 'Contoh: Penggunaan bahan untuk operasional cafe'
                        ?>"
                    ></textarea>
                </div>

                <button type="submit" class="btn">
                    <?= $isMasuk ? 'Simpan Barang Masuk' : 'Simpan Barang Keluar' ?>
                </button>
            </form>
        </div>

        <div class="panel">
            <h2>📋 Riwayat <?= htmlspecialchars($judul) ?></h2>

            <p class="panel-desc">
                Maksimal 100 transaksi terbaru.
            </p>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>NO</th>
                            <th>NAMA BAHAN</th>
                            <th>JUMLAH</th>
                            <th>KETERANGAN</th>
                            <th>TANGGAL</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (count($riwayat) > 0): ?>
                        <?php foreach ($riwayat as $i => $item): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($item['nama']) ?></strong>
                                </td>
                                <td>
                                    <?= stokFormat($item['jumlah']) ?>
                                    <?= htmlspecialchars($item['satuan']) ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($item['keterangan'] ?: '-') ?>
                                </td>
                                <td>
                                    <?= date('d/m/Y H:i', strtotime($item['created_at'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="empty">
                                Belum ada riwayat transaksi.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </section>

    <div class="footer">
        © <?= date('Y') ?> Polly Cafe | Management System
    </div>

</main>

<script>
const ingredientSelect = document.getElementById('ingredientSelect');
const stockInfo = document.getElementById('stockInfo');

ingredientSelect.addEventListener('change', function() {
    const option = this.options[this.selectedIndex];

    if (!option.value) {
        stockInfo.textContent =
            'Pilih bahan baku untuk melihat stok saat ini.';
        return;
    }

    const stok = option.dataset.stok;
    const satuan = option.dataset.satuan;

    stockInfo.textContent =
        'Stok saat ini: ' + stok + ' ' + satuan;
});
</script>

</body>
</html>
