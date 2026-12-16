
<?php
require_once "../config/database.php";

$pesan = "";
$error = "";

// ID akun Admin Polly Cafe di tabel users
$userId = 4;

// ========================================
// PROSES PERUBAHAN STATUS PESANAN
// ========================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["ubah_status"])) {

    $id = (int) ($_POST["order_id"] ?? 0);
    $statusBaru = strtoupper(trim($_POST["status"] ?? ""));

    $statusValid = ["PENDING", "PROSES", "SELESAI", "BATAL"];

    if ($id <= 0 || !in_array($statusBaru, $statusValid, true)) {

        $error = "Data pesanan atau status tidak valid.";

    } else {

        try {

            $pdo->beginTransaction();

            // Mengunci data pesanan agar tidak diproses bersamaan
            $stmt = $pdo->prepare("
                SELECT id, status
                FROM orders
                WHERE id = ?
                FOR UPDATE
            ");
            $stmt->execute([$id]);

            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                throw new Exception("Pesanan tidak ditemukan.");
            }

            $statusLama = strtoupper($order["status"]);

            // Jika status tidak berubah
            if ($statusLama === $statusBaru) {

                $pesan = "Status pesanan tidak mengalami perubahan.";

            }

            // Pesanan yang sudah selesai tidak dapat diubah lagi
            elseif ($statusLama === "SELESAI") {

                throw new Exception(
                    "Pesanan yang sudah selesai tidak dapat diubah lagi."
                );

            }

            // Pesanan yang sudah dibatalkan tidak dapat diproses kembali
            elseif ($statusLama === "BATAL") {

                throw new Exception(
                    "Pesanan yang sudah dibatalkan tidak dapat diubah lagi."
                );

            }

            // Pesanan yang sudah diproses tidak boleh dikembalikan
            // ke PENDING atau dibatalkan tanpa pengembalian stok
            elseif (
                $statusLama === "PROSES" &&
                in_array($statusBaru, ["PENDING", "BATAL"], true)
            ) {

                throw new Exception(
                    "Pesanan sudah diproses dan stok sudah dikurangi. Status tidak dapat dikembalikan ke Menunggu atau Dibatalkan."
                );

            }

            // PENDING hanya boleh menjadi PROSES atau BATAL
            elseif (
                $statusLama === "PENDING" &&
                !in_array($statusBaru, ["PROSES", "BATAL"], true)
            ) {

                throw new Exception(
                    "Pesanan yang masih menunggu harus diproses atau dibatalkan terlebih dahulu."
                );

            }

            // PROSES hanya boleh menjadi SELESAI
            elseif (
                $statusLama === "PROSES" &&
                $statusBaru !== "SELESAI"
            ) {

                throw new Exception("Perubahan status tidak diperbolehkan.");

            }

            // ========================================
            // PENDING MENJADI PROSES
            // OTOMATIS MENGURANGI STOK BAHAN BAKU
            // ========================================

            elseif ($statusLama === "PENDING" && $statusBaru === "PROSES") {

                // Pastikan akun pencatat transaksi tersedia
                $stmtUser = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE id = ? AND role = 'ADMIN'
                ");
                $stmtUser->execute([$userId]);

                if (!$stmtUser->fetchColumn()) {
                    throw new Exception(
                        "Akun pencatat transaksi tidak ditemukan di tabel users."
                    );
                }

                // Cegah pengurangan stok dua kali
                $stmtCek = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM stock_transactions
                    WHERE order_id = ?
                    AND jenis = 'KELUAR'
                ");
                $stmtCek->execute([$id]);

                if ((int) $stmtCek->fetchColumn() > 0) {
                    throw new Exception(
                        "Stok untuk pesanan ini sudah pernah dikurangi."
                    );
                }

                // Periksa apakah pesanan memiliki item
                $stmtItem = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM order_items
                    WHERE order_id = ?
                ");
                $stmtItem->execute([$id]);

                if ((int) $stmtItem->fetchColumn() === 0) {
                    throw new Exception(
                        "Pesanan tidak memiliki detail menu."
                    );
                }

                // Periksa menu yang belum memiliki resep
                $stmtResep = $pdo->prepare("
                    SELECT
                        oi.menu_id,
                        COALESCE(m.nama, 'Menu tidak ditemukan') AS nama_menu,
                        COUNT(r.id) AS jumlah_resep
                    FROM order_items oi
                    LEFT JOIN menu m
                        ON oi.menu_id = m.id
                    LEFT JOIN recipes r
                        ON oi.menu_id = r.menu_id
                    WHERE oi.order_id = ?
                    GROUP BY oi.menu_id, m.nama
                    HAVING COUNT(r.id) = 0
                ");
                $stmtResep->execute([$id]);

                $menuTanpaResep = $stmtResep->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($menuTanpaResep)) {

                    $namaMenu = array_column(
                        $menuTanpaResep,
                        "nama_menu"
                    );

                    throw new Exception(
                        "Resep belum tersedia untuk menu: " .
                        implode(", ", $namaMenu) .
                        ". Lengkapi resep terlebih dahulu."
                    );
                }

                // Hitung kebutuhan bahan berdasarkan jumlah pesanan
                $sqlBahan = "
                    SELECT
                        r.ingredient_id,
                        i.nama AS nama_bahan,
                        i.satuan,
                        SUM(oi.jumlah * r.jumlah_bahan) AS total_kebutuhan
                    FROM order_items oi
                    INNER JOIN recipes r
                        ON oi.menu_id = r.menu_id
                    INNER JOIN ingredients i
                        ON r.ingredient_id = i.id
                    WHERE oi.order_id = ?
                    GROUP BY
                        r.ingredient_id,
                        i.nama,
                        i.satuan
                ";

                $stmtBahan = $pdo->prepare($sqlBahan);
                $stmtBahan->execute([$id]);

                $daftarBahan = $stmtBahan->fetchAll(PDO::FETCH_ASSOC);

                if (empty($daftarBahan)) {
                    throw new Exception(
                        "Data kebutuhan bahan baku dari resep tidak ditemukan."
                    );
                }

                // Periksa seluruh stok sebelum melakukan pengurangan
                foreach ($daftarBahan as $bahan) {

                    $kebutuhan = (float) $bahan["total_kebutuhan"];

                    if ($kebutuhan <= 0) {
                        throw new Exception(
                            "Jumlah resep bahan " .
                            $bahan["nama_bahan"] .
                            " tidak valid."
                        );
                    }

                    // Kunci baris bahan baku
                    $stmtStok = $pdo->prepare("
                        SELECT stok
                        FROM ingredients
                        WHERE id = ?
                        FOR UPDATE
                    ");
                    $stmtStok->execute([
                        $bahan["ingredient_id"]
                    ]);

                    $stokSekarang = $stmtStok->fetchColumn();

                    if ($stokSekarang === false) {
                        throw new Exception(
                            "Bahan baku " .
                            $bahan["nama_bahan"] .
                            " tidak ditemukan."
                        );
                    }

                    if ((float) $stokSekarang + 0.000001 < $kebutuhan) {

                        throw new Exception(
                            "Stok " . $bahan["nama_bahan"] .
                            " tidak mencukupi. Stok tersedia: " .
                            $stokSekarang . " " . $bahan["satuan"] .
                            ", sedangkan kebutuhan: " .
                            $kebutuhan . " " . $bahan["satuan"] . "."
                        );
                    }
                }

                // Semua stok mencukupi, lakukan pengurangan
                foreach ($daftarBahan as $bahan) {

                    $ingredientId = (int) $bahan["ingredient_id"];
                    $jumlahKeluar = (float) $bahan["total_kebutuhan"];

                    $stmtKurangi = $pdo->prepare("
                        UPDATE ingredients
                        SET stok = stok - ?
                        WHERE id = ?
                        AND stok >= ?
                    ");

                    $stmtKurangi->execute([
                        $jumlahKeluar,
                        $ingredientId,
                        $jumlahKeluar
                    ]);

                    if ($stmtKurangi->rowCount() !== 1) {
                        throw new Exception(
                            "Gagal mengurangi stok bahan " .
                            $bahan["nama_bahan"] . "."
                        );
                    }

                    // Simpan riwayat pengeluaran stok
                    $stmtTransaksi = $pdo->prepare("
                        INSERT INTO stock_transactions
                        (
                            ingredient_id,
                            order_id,
                            user_id,
                            jenis,
                            jumlah,
                            keterangan
                        )
                        VALUES (?, ?, ?, 'KELUAR', ?, ?)
                    ");

                    $keterangan = "Penggunaan bahan baku untuk pesanan #" . $id;

                    $stmtTransaksi->execute([
                        $ingredientId,
                        $id,
                        $userId,
                        $jumlahKeluar,
                        $keterangan
                    ]);
                }

                // Perbarui status setelah seluruh stok berhasil dikurangi
                $stmtUpdate = $pdo->prepare("
                    UPDATE orders
                    SET status = 'PROSES',
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmtUpdate->execute([$id]);

                $pesan = "Pesanan berhasil diproses. Stok bahan baku otomatis dikurangi sesuai resep.";

            }

            // ========================================
            // PENDING MENJADI BATAL
            // ========================================

            elseif ($statusLama === "PENDING" && $statusBaru === "BATAL") {

                $stmtUpdate = $pdo->prepare("
                    UPDATE orders
                    SET status = 'BATAL',
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmtUpdate->execute([$id]);

                $pesan = "Pesanan berhasil dibatalkan.";

            }

            // ========================================
            // PROSES MENJADI SELESAI
            // ========================================

            elseif ($statusLama === "PROSES" && $statusBaru === "SELESAI") {

                $stmtUpdate = $pdo->prepare("
                    UPDATE orders
                    SET status = 'SELESAI',
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmtUpdate->execute([$id]);

                $pesan = "Pesanan berhasil diselesaikan.";

            }

            else {
                throw new Exception("Perubahan status tidak diperbolehkan.");
            }

            $pdo->commit();

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

// ========================================
// MENGAMBIL DATA PESANAN
// ========================================

try {

    $sql = "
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
    ";

    $stmt = $pdo->query($sql);
    $pesanan = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $pesanan = [];
    $error = "Gagal mengambil data pesanan: " . $e->getMessage();
}

// ========================================
// MENGAMBIL DETAIL ITEM PESANAN
// ========================================

$detailPesanan = [];

if (!empty($pesanan)) {

    $ids = array_column($pesanan, "id");
    $placeholders = implode(",", array_fill(0, count($ids), "?"));

    try {

        $sqlDetail = "
            SELECT
                oi.order_id,
                oi.jumlah,
                oi.harga_satuan,
                oi.catatan,
                m.nama
            FROM order_items oi
            LEFT JOIN menu m ON oi.menu_id = m.id
            WHERE oi.order_id IN ($placeholders)
            ORDER BY oi.id ASC
        ";

        $stmtDetail = $pdo->prepare($sqlDetail);
        $stmtDetail->execute($ids);

        foreach ($stmtDetail->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $detailPesanan[$item["order_id"]][] = $item;
        }

    } catch (PDOException $e) {

        $error = "Gagal mengambil detail pesanan: " . $e->getMessage();
    }
}

// ========================================
// FUNGSI FORMAT TAMPILAN
// ========================================

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

function statusLabel($status) {
    return match (strtoupper($status)) {
        "PENDING" => "Menunggu",
        "PROSES" => "Diproses",
        "SELESAI" => "Selesai",
        "BATAL" => "Dibatalkan",
        default => $status
    };
}
?>


<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="refresh" content="20">

<title>Manajemen Pesanan | Polly Cafe</title>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: 'Inter', sans-serif;
    background: #f5f6fc;
    color: #26345f;
}

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    left: 0;
    top: 0;
    padding: 28px 18px;
    background: linear-gradient(180deg, #293b83, #6745a5);
    color: white;
}

.brand {
    font-size: 23px;
    font-weight: 800;
    margin-bottom: 5px;
}

.subtitle {
    font-size: 10px;
    opacity: .8;
    margin-bottom: 35px;
}

.menu-title {
    font-size: 11px;
    opacity: .7;
    margin: 20px 10px 10px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 13px 14px;
    margin-bottom: 8px;
    border-radius: 9px;
    font-size: 13px;
}

.sidebar a:hover,
.sidebar a.active {
    background: rgba(255,255,255,.2);
}

.main {
    margin-left: 250px;
    padding: 32px;
}

.header {
    margin-bottom: 25px;
}

.header h1 {
    font-size: 25px;
    margin: 0 0 8px;
}

.header p {
    color: #858ca5;
    font-size: 13px;
    margin: 0;
}

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    background: #e8f7ed;
    color: #247443;
    font-size: 13px;
}

.alert.error {
    background: #fdecec;
    color: #b42318;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.stat {
    background: white;
    border-radius: 13px;
    padding: 20px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.stat span {
    font-size: 12px;
    color: #858ca5;
}

.stat h2 {
    margin: 10px 0 0;
    font-size: 26px;
}

.panel {
    background: white;
    padding: 22px;
    border-radius: 14px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.panel h2 {
    font-size: 17px;
    margin: 0 0 18px;
}

.order {
    border: 1px solid #e8eaf2;
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 15px;
}

.order-header {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 13px;
}

.order-number {
    font-weight: 700;
    font-size: 15px;
}

.order-info {
    color: #858ca5;
    font-size: 12px;
    margin-top: 6px;
}

.status {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.pending {
    background: #fff3d7;
    color: #a66b00;
}

.proses {
    background: #e5edff;
    color: #3456a5;
}

.selesai {
    background: #e4f7eb;
    color: #21804a;
}

.batal {
    background: #fde8e8;
    color: #b42318;
}

.item {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    font-size: 13px;
    padding: 9px 0;
    border-bottom: 1px solid #f0f1f5;
}

.item:last-child {
    border-bottom: none;
}

.item small {
    display: block;
    color: #858ca5;
    margin-top: 4px;
}

.total {
    text-align: right;
    font-weight: 700;
    margin-top: 13px;
    font-size: 14px;
}

.action {
    display: flex;
    justify-content: flex-end;
    margin-top: 15px;
}

select {
    padding: 10px;
    border: 1px solid #dce0ed;
    border-radius: 7px;
    background: white;
}

button {
    background: #4657a2;
    color: white;
    border: none;
    border-radius: 7px;
    padding: 10px 16px;
    margin-left: 7px;
    cursor: pointer;
}

button:hover {
    background: #34458b;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #858ca5;
    font-size: 13px;
}

@media(max-width: 950px) {
    .sidebar {
        width: 190px;
    }

    .main {
        margin-left: 190px;
        padding: 20px;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media print {
    .sidebar, .action {
        display: none;
    }

    .main {
        margin: 0;
        padding: 10px;
    }
}
/* SIDEBAR POLLY CAFE */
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
    bottom: 25px;
    left: 25px;
    right: 25px;
    background: rgba(255,255,255,.12);
    padding: 15px;
    border-radius: 12px;
    font-size: 11px;
    line-height: 1.6;
    color: #e8e4ff;
}

.sidebar .logout-link {
    display: block;
    margin-top: 12px;
    padding: 10px;
    text-align: center;
    background: rgba(255,255,255,.18);
    color: white;
    border-radius: 8px;
}

.main {
    margin-left: 255px;
    padding: 30px 35px;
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

    <a href="index.php" class="active">
        <span class="nav-icon">📋</span>
        <span>Manajemen Pemesanan</span>
    </a>

    <div class="sidebar-footer">
        <strong>Polly Cafe</strong><br>
        Sistem Informasi Manajemen Stok Bahan Baku
        <a href="../logout.php" class="logout-link">↪ Logout</a>
    </div>

</aside>
<main class="main">

    <div class="header">
        <h1>Manajemen Pesanan</h1>
        <p>Kelola pesanan pelanggan Polly Cafe yang masuk melalui QR Code.</p>
    </div>

    <?php if ($pesan): ?>
        <div class="alert">
            <?= htmlspecialchars($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php
    $total = count($pesanan);
    $menunggu = 0;
    $diproses = 0;
    $selesai = 0;
    $dibatalkan = 0;

    foreach ($pesanan as $p) {
        switch (strtoupper($p["status"])) {
            case "PENDING": $menunggu++; break;
            case "PROSES": $diproses++; break;
            case "SELESAI": $selesai++; break;
            case "BATAL": $dibatalkan++; break;
        }
    }
    ?>

    <div class="stats">
        <div class="stat">
            <span>Total Pesanan</span>
            <h2><?= $total ?></h2>
        </div>

        <div class="stat">
            <span>Menunggu</span>
            <h2><?= $menunggu ?></h2>
        </div>

        <div class="stat">
            <span>Diproses</span>
            <h2><?= $diproses ?></h2>
        </div>

        <div class="stat">
            <span>Selesai</span>
            <h2><?= $selesai ?></h2>
        </div>
    </div>

    <section class="panel">
        <h2>Daftar Pesanan Masuk</h2>

        <?php if (empty($pesanan)): ?>

            <div class="empty">
                Belum ada pesanan masuk dari pelanggan.
            </div>

        <?php else: ?>

            <?php foreach ($pesanan as $p): ?>

                <?php
                $statusClass = match (strtoupper($p["status"])) {
                    "PENDING" => "pending",
                    "PROSES" => "proses",
                    "SELESAI" => "selesai",
                    "BATAL" => "batal",
                    default => "pending"
                };
                ?>

                <div class="order">

                    <div class="order-header">
                        <div>
                            <div class="order-number">
                                Pesanan #<?= htmlspecialchars($p["nomor_pesanan"]) ?>
                            </div>

                            <div class="order-info">
                                Meja <?= htmlspecialchars($p["nomor_meja"] ?? "-") ?>
                                ·
                                <?= htmlspecialchars($p["created_at"]) ?>
                            </div>
                        </div>

                        <span class="status <?= $statusClass ?>">
                            <?= htmlspecialchars(statusLabel($p["status"])) ?>
                        </span>
                    </div>

                    <div>
                        <?php foreach ($detailPesanan[$p["id"]] ?? [] as $item): ?>

                            <div class="item">
                                <div>
                                    <strong>
                                        <?= htmlspecialchars($item["nama"] ?? "Menu dihapus") ?>
                                    </strong>

                                    <small>
                                        <?= (int)$item["jumlah"] ?> x
                                        <?= rupiah($item["harga_satuan"]) ?>
                                    </small>

                                    <?php if (!empty($item["catatan"])): ?>
                                        <small>
                                            Catatan: <?= htmlspecialchars($item["catatan"]) ?>
                                        </small>
                                    <?php endif; ?>
                                </div>

                                <strong>
                                    <?= rupiah($item["jumlah"] * $item["harga_satuan"]) ?>
                                </strong>
                            </div>

                        <?php endforeach; ?>
                    </div>

                    <div class="total">
                        Total: <?= rupiah($p["total_harga"]) ?>
                    </div>

                    <form method="POST" class="action">
                        <input type="hidden" name="order_id"
                               value="<?= (int)$p["id"] ?>">

                        <select name="status">
                            <option value="PENDING"
                                <?= strtoupper($p["status"]) === "PENDING" ? "selected" : "" ?>>
                                Menunggu
                            </option>

                            <option value="PROSES"
                                <?= strtoupper($p["status"]) === "PROSES" ? "selected" : "" ?>>
                                Diproses
                            </option>

                            <option value="SELESAI"
                                <?= strtoupper($p["status"]) === "SELESAI" ? "selected" : "" ?>>
                                Selesai
                            </option>

                            <option value="BATAL"
                                <?= strtoupper($p["status"]) === "BATAL" ? "selected" : "" ?>>
                                Dibatalkan
                            </option>
                        </select>

                        <button type="submit" name="ubah_status">
                            Simpan Status
                        </button>
                    </form>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
