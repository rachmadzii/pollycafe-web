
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

            if ($statusLama === $statusBaru) {
                $pesan = "Status pesanan tidak mengalami perubahan.";
            }

            elseif ($statusLama === "SELESAI") {
                throw new Exception(
                    "Pesanan yang sudah selesai tidak dapat diubah lagi."
                );
            }

            elseif ($statusLama === "BATAL") {
                throw new Exception(
                    "Pesanan yang sudah dibatalkan tidak dapat diproses kembali."
                );
            }

            elseif (
                $statusLama === "PROSES" &&
                in_array($statusBaru, ["PENDING", "BATAL"], true)
            ) {
                throw new Exception(
                    "Pesanan sudah diproses dan stok sudah dikurangi. Status tidak dapat dikembalikan ke Menunggu atau Dibatalkan."
                );
            }

            elseif (
                $statusLama === "PENDING" &&
                !in_array($statusBaru, ["PROSES", "BATAL"], true)
            ) {
                throw new Exception(
                    "Pesanan yang masih menunggu harus diproses atau dibatalkan terlebih dahulu."
                );
            }

            elseif (
                $statusLama === "PROSES" &&
                $statusBaru !== "SELESAI"
            ) {
                throw new Exception("Perubahan status tidak diperbolehkan.");
            }

            // ========================================
            // PENDING MENJADI PROSES
            // OTOMATIS MENGURANGI STOK
            // ========================================

            elseif ($statusLama === "PENDING" && $statusBaru === "PROSES") {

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

                // Periksa detail pesanan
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

                // Periksa menu tanpa resep
                $stmtResep = $pdo->prepare("
                    SELECT
                        oi.menu_id,
                        COALESCE(m.nama, 'Menu tidak ditemukan') AS nama_menu,
                        COUNT(r.id) AS jumlah_resep
                    FROM order_items oi
                    LEFT JOIN menu m ON oi.menu_id = m.id
                    LEFT JOIN recipes r ON oi.menu_id = r.menu_id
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

                // Hitung kebutuhan bahan dari resep
                $sqlBahan = "
                    SELECT
                        r.ingredient_id,
                        i.nama AS nama_bahan,
                        i.satuan,
                        SUM(oi.jumlah * r.jumlah_bahan) AS total_kebutuhan
                    FROM order_items oi
                    INNER JOIN recipes r ON oi.menu_id = r.menu_id
                    INNER JOIN ingredients i ON r.ingredient_id = i.id
                    WHERE oi.order_id = ?
                    GROUP BY r.ingredient_id, i.nama, i.satuan
                ";

                $stmtBahan = $pdo->prepare($sqlBahan);
                $stmtBahan->execute([$id]);

                $daftarBahan = $stmtBahan->fetchAll(PDO::FETCH_ASSOC);

                if (empty($daftarBahan)) {
                    throw new Exception(
                        "Data kebutuhan bahan baku dari resep tidak ditemukan."
                    );
                }

                // Periksa seluruh stok sebelum pengurangan
                foreach ($daftarBahan as $bahan) {

                    $kebutuhan = (float) $bahan["total_kebutuhan"];

                    if ($kebutuhan <= 0) {
                        throw new Exception(
                            "Jumlah resep bahan " .
                            $bahan["nama_bahan"] .
                            " tidak valid."
                        );
                    }

                    $stmtStok = $pdo->prepare("
                        SELECT stok
                        FROM ingredients
                        WHERE id = ?
                        FOR UPDATE
                    ");
                    $stmtStok->execute([$bahan["ingredient_id"]]);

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

                // Kurangi stok dan catat transaksi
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
    switch (strtoupper($status)) {
        case "PENDING":
            return "Menunggu";
        case "PROSES":
            return "Diproses";
        case "SELESAI":
            return "Selesai";
        case "BATAL":
            return "Dibatalkan";
        default:
            return $status;
    }
}

// ========================================
// STATISTIK PESANAN
// ========================================

$total = count($pesanan);
$menunggu = 0;
$diproses = 0;
$selesai = 0;
$dibatalkan = 0;

foreach ($pesanan as $p) {
    switch (strtoupper($p["status"])) {
        case "PENDING":
            $menunggu++;
            break;
        case "PROSES":
            $diproses++;
            break;
        case "SELESAI":
            $selesai++;
            break;
        case "BATAL":
            $dibatalkan++;
            break;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="refresh" content="20">

<title>Manajemen Pesanan | Polly Cafe</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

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
    --green-soft: #E8F2EB;
    --red-soft: #FBEAE7;
    --yellow-soft: #F8F0DD;
    --blue-soft: #E8F0EF;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: 'DM Sans', sans-serif;
    background: var(--ivory);
    color: var(--charcoal);
}

.sidebar {
    width: 255px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    padding: 28px 18px;
    background: var(--teal);
    color: white;
    z-index: 10;
    display: flex;
    flex-direction: column;
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 10px;
    margin-bottom: 43px;
}

.logo-icon {
    width: 45px;
    height: 45px;
    background: rgba(255,255,255,.12);
    border: 1px solid rgba(197,163,101,.55);
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 23px;
}

.logo h2 {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    margin: 0;
    font-weight: 700;
}

.logo p {
    font-size: 9px;
    letter-spacing: 1.5px;
    color: #D7D8CA;
    margin: 4px 0 0;
}

.menu-label {
    color: #BFCBC2;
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
    color: #E4ECE6;
    text-decoration: none;
    padding: 13px 14px;
    margin-bottom: 7px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 500;
    transition: .2s;
}

.sidebar a:hover,
.sidebar a.active {
    background: rgba(255,255,255,.12);
    color: white;
}

.sidebar a.active {
    border-left: 3px solid var(--gold);
}

.nav-icon {
    font-size: 18px;
    width: 23px;
    text-align: center;
}

.sidebar-footer {
    margin-top: auto;
    background: rgba(255,255,255,.08);
    border: 1px solid rgba(255,255,255,.09);
    padding: 15px;
    border-radius: 12px;
    font-size: 11px;
    line-height: 1.7;
    color: #DCE5DE;
}

.sidebar-footer strong {
    color: var(--gold);
}

.sidebar .logout-link {
    display: block;
    margin-top: 12px;
    padding: 10px;
    text-align: center;
    background: rgba(255,255,255,.12);
    color: white;
    border-radius: 8px;
}

.sidebar .logout-link:hover {
    background: rgba(255,255,255,.2);
}

.main {
    margin-left: 255px;
    padding: 34px 38px;
    min-height: 100vh;
}

.header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 27px;
}

.header h1 {
    font-family: 'Playfair Display', serif;
    font-size: 30px;
    color: var(--teal);
    margin: 0 0 7px;
}

.header p {
    color: var(--muted);
    font-size: 13px;
    margin: 0;
}

.header-tag {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 30px;
    padding: 10px 15px;
    color: var(--teal);
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.alert {
    padding: 14px 17px;
    border-radius: 10px;
    margin-bottom: 18px;
    background: var(--green-soft);
    border: 1px solid #D2E5D7;
    color: #28613C;
    font-size: 13px;
}

.alert.error {
    background: var(--red-soft);
    border-color: #F1D2CC;
    color: #A53C31;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 25px;
}

.stat {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 5px 18px rgba(36,43,41,.035);
    position: relative;
    overflow: hidden;
}

.stat::after {
    content: "";
    position: absolute;
    width: 5px;
    height: 45px;
    top: 20px;
    left: 0;
    background: var(--gold);
    border-radius: 0 5px 5px 0;
}

.stat span {
    font-size: 12px;
    color: var(--muted);
    font-weight: 600;
}

.stat h2 {
    margin: 10px 0 0;
    font-size: 29px;
    color: var(--teal);
    font-weight: 800;
}

.stat-icon {
    float: right;
    font-size: 22px;
    opacity: .65;
}

.panel {
    background: var(--white);
    padding: 25px;
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: 0 5px 20px rgba(36,43,41,.035);
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--border);
}

.panel-heading h2 {
    font-family: 'Playfair Display', serif;
    color: var(--teal);
    font-size: 20px;
    margin: 0;
}

.panel-heading span {
    font-size: 11px;
    color: var(--muted);
}

.order {
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 20px;
    margin-bottom: 15px;
    transition: .2s;
    background: #FFFEFC;
}

.order:hover {
    border-color: #D8C49D;
    box-shadow: 0 5px 15px rgba(36,43,41,.04);
}

.order:last-child {
    margin-bottom: 0;
}

.order-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 15px;
    padding-bottom: 14px;
    border-bottom: 1px dashed var(--border);
}

.order-number {
    font-weight: 800;
    font-size: 15px;
    color: var(--teal);
}

.order-info {
    color: var(--muted);
    font-size: 11px;
    margin-top: 6px;
}

.status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 12px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 700;
}

.status::before {
    content: "";
    width: 6px;
    height: 6px;
    background: currentColor;
    border-radius: 50%;
}

.pending {
    background: var(--yellow-soft);
    color: #997020;
}

.proses {
    background: var(--blue-soft);
    color: #27605D;
}

.selesai {
    background: var(--green-soft);
    color: #34734B;
}

.batal {
    background: var(--red-soft);
    color: #B34A40;
}

.item {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    font-size: 13px;
    padding: 11px 0;
    border-bottom: 1px solid #F1EEE7;
}

.item:last-child {
    border-bottom: none;
}

.item strong {
    color: var(--charcoal);
}

.item small {
    display: block;
    color: var(--muted);
    margin-top: 5px;
    font-size: 11px;
    line-height: 1.5;
}

.item-price {
    white-space: nowrap;
    font-weight: 700;
    color: var(--teal);
}

.total {
    text-align: right;
    font-weight: 800;
    margin-top: 15px;
    padding-top: 13px;
    border-top: 1px solid var(--border);
    font-size: 15px;
    color: var(--teal);
}

.action {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 8px;
    margin-top: 16px;
}

select {
    min-width: 145px;
    padding: 11px 13px;
    border: 1px solid #DEDACF;
    border-radius: 8px;
    background: white;
    color: var(--charcoal);
    font-family: inherit;
    font-size: 12px;
    outline: none;
}

select:focus {
    border-color: var(--teal-light);
    box-shadow: 0 0 0 3px rgba(7,63,64,.08);
}

button {
    background: var(--teal);
    color: white;
    border: none;
    border-radius: 8px;
    padding: 11px 17px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s;
}

button:hover {
    background: var(--teal-light);
}

.empty {
    text-align: center;
    padding: 55px 20px;
    color: var(--muted);
    font-size: 13px;
}

.empty-icon {
    font-size: 38px;
    margin-bottom: 12px;
}

.empty strong {
    display: block;
    color: var(--teal);
    font-size: 15px;
    margin-bottom: 6px;
}

@media(max-width: 1100px) {
    .main {
        padding: 25px;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 750px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
        padding: 18px;
    }

    .logo {
        margin-bottom: 20px;
    }

    .sidebar-footer {
        position: static;
        margin-top: 15px;
    }

    .main {
        margin-left: 0;
        padding: 22px 16px;
    }

    .header {
        align-items: flex-start;
        flex-direction: column;
    }

    .header h1 {
        font-size: 25px;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
        gap: 10px;
    }

    .stat {
        padding: 16px;
    }

    .stat h2 {
        font-size: 24px;
    }

    .panel {
        padding: 17px;
    }

    .action {
        flex-direction: column;
        align-items: stretch;
    }

    .action select,
    .action button {
        width: 100%;
    }

    .order {
        padding: 15px;
    }
}

@media(max-width: 400px) {
    .stats {
        grid-template-columns: 1fr 1fr;
    }

    .stat span {
        font-size: 10px;
    }

    .stat h2 {
        font-size: 21px;
    }
}

@media print {
    .sidebar,
    .action,
    .header-tag {
        display: none;
    }

    .main {
        margin: 0;
        padding: 10px;
    }

    body {
        background: white;
    }

    .order {
        break-inside: avoid;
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

    <a href="../barang_masuk/index.php">
        <span class="nav-icon">↙</span>
        <span>Barang Masuk</span>
    </a>

    <a href="../barang_keluar/index.php">
        <span class="nav-icon">↗</span>
        <span>Barang Keluar</span>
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
        <div>
            <h1>Manajemen Pesanan</h1>
            <p>Kelola pesanan pelanggan Polly Cafe yang masuk melalui QR Code.</p>
        </div>

        <div class="header-tag">
            ☕ POLLY CAFE MANAGEMENT
        </div>
    </div>

    <?php if ($pesan): ?>
        <div class="alert">
            ✓ <?= htmlspecialchars($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error">
            ⚠ <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="stats">

        <div class="stat">
            <span class="stat-icon">📋</span>
            <span>Total Pesanan</span>
            <h2><?= $total ?></h2>
        </div>

        <div class="stat">
            <span class="stat-icon">🕒</span>
            <span>Menunggu</span>
            <h2><?= $menunggu ?></h2>
        </div>

        <div class="stat">
            <span class="stat-icon">☕</span>
            <span>Diproses</span>
            <h2><?= $diproses ?></h2>
        </div>

        <div class="stat">
            <span class="stat-icon">✓</span>
            <span>Selesai</span>
            <h2><?= $selesai ?></h2>
        </div>

    </div>

    <section class="panel">

        <div class="panel-heading">
            <h2>Daftar Pesanan Masuk</h2>
            <span><?= $total ?> pesanan tercatat</span>
        </div>

        <?php if (empty($pesanan)): ?>

            <div class="empty">
                <div class="empty-icon">☕</div>
                <strong>Belum Ada Pesanan</strong>
                Belum ada pesanan masuk dari pelanggan.
            </div>

        <?php else: ?>

            <?php foreach ($pesanan as $p): ?>

                <?php
                $statusClass = "pending";
                switch (strtoupper($p["status"])) {
                    case "PENDING":
                        $statusClass = "pending";
                        break;
                    case "PROSES":
                        $statusClass = "proses";
                        break;
                    case "SELESAI":
                        $statusClass = "selesai";
                        break;
                    case "BATAL":
                        $statusClass = "batal";
                        break;
                }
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

                                <div class="item-price">
                                    <?= rupiah($item["jumlah"] * $item["harga_satuan"]) ?>
                                </div>

                            </div>

                        <?php endforeach; ?>
                    </div>

                    <div class="total">
                        Total: <?= rupiah($p["total_harga"]) ?>
                    </div>

                    <form method="POST" class="action">

                        <input
                            type="hidden"
                            name="order_id"
                            value="<?= (int)$p["id"] ?>"
                        >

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
