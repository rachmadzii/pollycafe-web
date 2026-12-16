
<?php
session_start();
require_once "../config/database.php";

// =============================================
// KEAMANAN: KHUSUS PEMILIK
// =============================================
if (
    !isset($_SESSION['owner_id']) ||
    ($_SESSION['role'] ?? '') !== 'PEMILIK'
) {
    header("Location: ../login.php");
    exit;
}

$namaPemilik = $_SESSION['owner_nama'] ?? 'Pemilik Polly Cafe';

// =============================================
// FILTER TANGGAL DAN JENIS LAPORAN
// =============================================
$jenis = $_GET['jenis'] ?? 'persediaan';

$daftarJenis = [
    'persediaan',
    'pemesanan',
    'penjualan',
    'transaksi'
];

if (!in_array($jenis, $daftarJenis, true)) {
    $jenis = 'persediaan';
}

$hariIni = date('Y-m-d');
$tanggalMulai = $_GET['mulai'] ?? date('Y-m-01');
$tanggalAkhir = $_GET['akhir'] ?? $hariIni;

function tanggalValid($tanggal) {
    $d = DateTime::createFromFormat('Y-m-d', $tanggal);
    return $d && $d->format('Y-m-d') === $tanggal;
}

if (!tanggalValid($tanggalMulai)) {
    $tanggalMulai = date('Y-m-01');
}

if (!tanggalValid($tanggalAkhir)) {
    $tanggalAkhir = $hariIni;
}

if ($tanggalMulai > $tanggalAkhir) {
    [$tanggalMulai, $tanggalAkhir] = [$tanggalAkhir, $tanggalMulai];
}

// =============================================
// FUNGSI BANTU
// =============================================
function h($nilai) {
    return htmlspecialchars((string)($nilai ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiahLaporan($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function namaStatus($status) {
    return match (strtoupper((string)$status)) {
        'PENDING' => 'Menunggu',
        'PROSES' => 'Diproses',
        'SELESAI' => 'Selesai',
        'BATAL' => 'Dibatalkan',
        default => $status
    };
}

function kolomTanggal($pdo, $tabel) {
    $kolom = $pdo->query("SHOW COLUMNS FROM `$tabel`")
                 ->fetchAll(PDO::FETCH_COLUMN);

    foreach (['created_at', 'tanggal', 'tanggal_transaksi', 'created_on'] as $c) {
        if (in_array($c, $kolom, true)) {
            return $c;
        }
    }

    return null;
}

function formatTanggal($tanggal) {
    if (!$tanggal) return '-';

    $waktu = strtotime($tanggal);
    return $waktu ? date('d/m/Y H:i', $waktu) : '-';
}

// =============================================
// LAPORAN PERSEDIAAN
// =============================================
$stmt = $pdo->query("
    SELECT id, nama, stok, satuan, stok_minimum
    FROM ingredients
    ORDER BY nama ASC
");

$dataPersediaan = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalBahan = count($dataPersediaan);
$totalMenipis = 0;

foreach ($dataPersediaan as $bahan) {
    if ((float)$bahan['stok'] <= (float)$bahan['stok_minimum']) {
        $totalMenipis++;
    }
}

$totalAman = $totalBahan - $totalMenipis;

// =============================================
// LAPORAN PEMESANAN
// =============================================
$kolomTanggalOrder = kolomTanggal($pdo, 'orders');

if (!$kolomTanggalOrder) {
    throw new Exception("Kolom tanggal pada tabel orders tidak ditemukan.");
}

$sqlPesanan = "
    SELECT
        o.id,
        o.nomor_pesanan,
        o.status,
        o.total_harga,
        o.`$kolomTanggalOrder` AS tanggal_pesanan,
        t.nomor_meja
    FROM orders o
    LEFT JOIN tables t ON o.table_id = t.id
    WHERE DATE(o.`$kolomTanggalOrder`) BETWEEN :mulai AND :akhir
    ORDER BY o.`$kolomTanggalOrder` DESC
";

$stmt = $pdo->prepare($sqlPesanan);
$stmt->execute([
    ':mulai' => $tanggalMulai,
    ':akhir' => $tanggalAkhir
]);

$dataPesanan = $stmt->fetchAll(PDO::FETCH_ASSOC);

// HITUNG STATUS PESANAN
$statusPesanan = [
    'PENDING' => 0,
    'PROSES' => 0,
    'SELESAI' => 0,
    'BATAL' => 0
];

foreach ($dataPesanan as $p) {
    $s = strtoupper($p['status']);

    if (isset($statusPesanan[$s])) {
        $statusPesanan[$s]++;
    }
}

// =============================================
// LAPORAN PENJUALAN
// HANYA PESANAN SELESAI
// =============================================
$dataPenjualan = [];
$totalPenjualan = 0;
$jumlahPenjualan = 0;

foreach ($dataPesanan as $pesanan) {
    if (strtoupper($pesanan['status']) === 'SELESAI') {
        $dataPenjualan[] = $pesanan;
        $totalPenjualan += (float)$pesanan['total_harga'];
        $jumlahPenjualan++;
    }
}

// =============================================
// LAPORAN TRANSAKSI STOK
// =============================================
$kolomTanggalStok = kolomTanggal($pdo, 'stock_transactions');

if (!$kolomTanggalStok) {
    throw new Exception(
        "Kolom tanggal pada tabel stock_transactions tidak ditemukan."
    );
}

$sqlTransaksi = "
    SELECT
        st.id,
        st.jenis,
        st.jumlah,
        st.keterangan,
        st.`$kolomTanggalStok` AS tanggal_transaksi,
        i.nama AS nama_bahan,
        i.satuan,
        st.order_id
    FROM stock_transactions st
    LEFT JOIN ingredients i ON st.ingredient_id = i.id
    WHERE DATE(st.`$kolomTanggalStok`) BETWEEN :mulai AND :akhir
    ORDER BY st.`$kolomTanggalStok` DESC
";

$stmt = $pdo->prepare($sqlTransaksi);
$stmt->execute([
    ':mulai' => $tanggalMulai,
    ':akhir' => $tanggalAkhir
]);

$dataTransaksi = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalMasuk = 0;
$totalKeluar = 0;
$totalPenyesuaian = 0;

foreach ($dataTransaksi as $transaksi) {
    $jenisTransaksi = strtoupper($transaksi['jenis']);
    $jumlah = (float)$transaksi['jumlah'];

    if ($jenisTransaksi === 'MASUK') {
        $totalMasuk += $jumlah;
    } elseif ($jenisTransaksi === 'KELUAR') {
        $totalKeluar += $jumlah;
    } elseif ($jenisTransaksi === 'PENYESUAIAN') {
        $totalPenyesuaian += $jumlah;
    }
}

// =============================================
// DATA EKSPOR EXCEL
// =============================================
$judulLaporan = '';
$headerExcel = [];
$barisExcel = [];

switch ($jenis) {
    case 'persediaan':
        $judulLaporan = 'Laporan Persediaan Bahan Baku';
        $headerExcel = [
            'No', 'Nama Bahan', 'Stok', 'Satuan',
            'Stok Minimum', 'Status'
        ];

        foreach ($dataPersediaan as $i => $item) {
            $status = (float)$item['stok'] <= (float)$item['stok_minimum']
                ? 'Stok Menipis' : 'Aman';

            $barisExcel[] = [
                $i + 1,
                $item['nama'],
                $item['stok'],
                $item['satuan'],
                $item['stok_minimum'],
                $status
            ];
        }
        break;

    case 'pemesanan':
        $judulLaporan = 'Laporan Pemesanan';
        $headerExcel = [
            'No', 'Nomor Pesanan', 'Nomor Meja',
            'Tanggal', 'Total', 'Status'
        ];

        foreach ($dataPesanan as $i => $item) {
            $barisExcel[] = [
                $i + 1,
                $item['nomor_pesanan'],
                $item['nomor_meja'] ?? '-',
                formatTanggal($item['tanggal_pesanan']),
                $item['total_harga'],
                namaStatus($item['status'])
            ];
        }
        break;

    case 'penjualan':
        $judulLaporan = 'Laporan Penjualan';
        $headerExcel = [
            'No', 'Nomor Pesanan', 'Tanggal', 'Total Penjualan'
        ];

        foreach ($dataPenjualan as $i => $item) {
            $barisExcel[] = [
                $i + 1,
                $item['nomor_pesanan'],
                formatTanggal($item['tanggal_pesanan']),
                $item['total_harga']
            ];
        }
        break;

    case 'transaksi':
        $judulLaporan = 'Laporan Transaksi Stok';
        $headerExcel = [
            'No', 'Tanggal', 'Nama Bahan', 'Jenis Transaksi',
            'Jumlah', 'Satuan', 'Keterangan', 'ID Pesanan'
        ];

        foreach ($dataTransaksi as $i => $item) {
            $barisExcel[] = [
                $i + 1,
                formatTanggal($item['tanggal_transaksi']),
                $item['nama_bahan'] ?? '-',
                $item['jenis'],
                $item['jumlah'],
                $item['satuan'] ?? '-',
                $item['keterangan'],
                $item['order_id'] ?? '-'
            ];
        }
        break;
}

// =============================================
// EKSPOR EXCEL
// =============================================
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    $namaFile = 'laporan_polly_cafe_' . $jenis . '_' . date('Ymd_His') . '.xls';

    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$namaFile\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "\xEF\xBB\xBF";
    ?>
    <html>
    <head><meta charset="UTF-8"></head>
    <body>
        <h2>POLLY CAFE</h2>
        <h3><?= h($judulLaporan) ?></h3>
        <p>Periode: <?= h($tanggalMulai) ?> sampai <?= h($tanggalAkhir) ?></p>

        <table border="1">
            <thead>
                <tr>
                    <?php foreach ($headerExcel as $kolom): ?>
                        <th><?= h($kolom) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($barisExcel): ?>
                    <?php foreach ($barisExcel as $baris): ?>
                        <tr>
                            <?php foreach ($baris as $nilai): ?>
                                <td><?= h($nilai) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?= count($headerExcel) ?>">
                            Tidak ada data pada periode ini.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($jenis === 'penjualan'): ?>
            <p>Jumlah pesanan selesai: <?= $jumlahPenjualan ?></p>
            <p>Total penjualan: <?= h(rupiahLaporan($totalPenjualan)) ?></p>
        <?php endif; ?>
    </body>
    </html>
    <?php
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan Pemilik | Polly Cafe</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter',sans-serif;background:#f5f6fc;color:#30345b}
.sidebar{width:255px;height:100vh;position:fixed;top:0;left:0;padding:28px 18px;color:white;background:linear-gradient(160deg,#293b83,#6745a5)}
.logo{display:flex;align-items:center;gap:12px;padding:0 10px;margin-bottom:45px}
.logo-icon{width:43px;height:43px;border-radius:13px;display:grid;place-items:center;font-size:23px;background:rgba(255,255,255,.18)}
.logo h2{font-size:20px;font-weight:800}
.logo p{color:#d9d5f5;font-size:10px;margin-top:3px}
.menu-label{color:#c5c3e7;font-size:10px;font-weight:700;letter-spacing:1.5px;padding:0 12px;margin-bottom:13px}
.sidebar a{display:flex;align-items:center;gap:13px;padding:14px;margin-bottom:8px;border-radius:11px;color:#e7e5fa;text-decoration:none;font-size:13px}
.sidebar a:hover,.sidebar a.active{background:rgba(255,255,255,.17);color:white}
.nav-icon{width:23px;font-size:19px;text-align:center}
.sidebar-footer{position:absolute;bottom:22px;left:25px;right:25px;color:#e8e4ff;font-size:11px;line-height:1.7}
.main{margin-left:255px;padding:30px 35px}
.topbar{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:25px}
.topbar h1{font-size:25px}
.topbar p{color:#9295a9;font-size:12px;margin-top:7px}
.profile{display:flex;align-items:center;gap:10px;padding:10px 15px;background:white;border-radius:12px}
.profile strong{display:block;font-size:12px}
.profile small{color:#999;font-size:10px}
.banner{padding:24px 28px;margin-bottom:23px;color:white;border-radius:17px;background:linear-gradient(110deg,#344b9c,#7950b5)}
.banner h2{font-size:20px;margin-bottom:8px}
.banner p{color:#e4e0fa;font-size:12px;line-height:1.7}
.panel{padding:23px;margin-bottom:22px;background:white;border:1px solid #f0eff8;border-radius:16px;box-shadow:0 4px 18px rgba(40,40,80,.04)}
.panel h2{font-size:16px;margin-bottom:7px}
.muted{color:#9295a9;font-size:11px}
.filter-form{display:flex;flex-wrap:wrap;align-items:end;gap:13px;margin-top:20px}
.field{display:flex;flex-direction:column;gap:7px}
.field label{font-size:11px;font-weight:700}
.field select,.field input{min-width:160px;padding:11px 12px;border:1px solid #e2e2ee;border-radius:9px;outline:none;font-family:inherit;font-size:12px;background:white}
.btn{display:inline-block;border:0;border-radius:9px;padding:12px 16px;font-family:inherit;font-size:11px;font-weight:700;text-decoration:none;cursor:pointer}
.btn-primary{color:white;background:linear-gradient(110deg,#344b9c,#7950b5)}
.btn-excel{color:#176b43;background:#e3f7eb}
.btn-print{color:#344b9c;background:#e9edff}
.report-tabs{display:grid;grid-template-columns:repeat(4,1fr);gap:13px;margin-bottom:22px}
.report-tab{display:block;padding:17px;color:#30345b;background:white;border:1px solid #eeedf5;border-radius:13px;text-decoration:none;transition:.2s}
.report-tab.active{border:2px solid #7655b9;background:#f4f0ff}
.report-tab span{display:block;font-size:22px;margin-bottom:9px}
.report-tab strong{display:block;font-size:12px}
.report-tab small{display:block;color:#9295a9;font-size:10px;margin-top:5px}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:13px;margin-bottom:20px}
.stat{background:#f8f8fc;padding:17px;border-radius:12px;border:1px solid #efeff6}
.stat span{color:#85899e;font-size:10px}
.stat h3{color:#30345b;font-size:22px;margin-top:8px}
.table-wrap{width:100%;overflow-x:auto;margin-top:18px}
table{width:100%;border-collapse:collapse;min-width:620px}
th{padding:13px 12px;text-align:left;color:#85899e;background:#f7f6fc;font-size:10px}
td{padding:14px 12px;border-bottom:1px solid #f0eff5;font-size:11px}
td:first-child{font-weight:600}
.badge{display:inline-block;padding:6px 9px;border-radius:20px;font-size:10px;font-weight:700}
.aman,.selesai,.masuk{color:#16834a;background:#e2f8eb}
.menipis,.pending{color:#a66b00;background:#fff3d7}
.proses{color:#3456a5;background:#e5edff}
.batal{color:#b42318;background:#fde8e8}
.keluar{color:#a44c37;background:#fff0e9}
.penyesuaian{color:#6941a5;background:#eee9ff}
.empty{text-align:center;color:#999;padding:28px}
.actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:20px}
.footer{padding:20px 0;text-align:center;color:#a0a2b2;font-size:10px}
@media(max-width:1100px){.report-tabs{grid-template-columns:repeat(2,1fr)}.stats{grid-template-columns:repeat(2,1fr)}}
@media(max-width:650px){
.sidebar{width:70px;padding:20px 8px}
.logo{justify-content:center;padding:0}
.logo h2,.logo p,.menu-label,.sidebar a span:not(.nav-icon),.sidebar-footer{display:none}
.sidebar a{justify-content:center;padding:14px 5px}
.main{margin-left:70px;padding:20px 12px}
.topbar{align-items:flex-start;flex-direction:column}
.report-tabs{grid-template-columns:1fr 1fr}
.stats{grid-template-columns:1fr 1fr}
.panel{padding:16px}
.field,.field select,.field input{width:100%}
.filter-form .btn{width:100%;text-align:center}
}
@media print{
body{background:white;color:#222}
.sidebar,.topbar,.banner,.report-tabs,.filter-panel,.actions,.footer{display:none!important}
.main{margin:0;padding:0}
.panel{box-shadow:none;border:0;padding:0}
.table-wrap{overflow:visible}
table{min-width:0;font-size:9px}
th,td{padding:7px 5px;font-size:9px}
.stats{grid-template-columns:repeat(4,1fr)}
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">
        <div class="logo-icon">☕</div>
        <div>
            <h2>Polly Cafe</h2>
            <p>OWNER MANAGEMENT</p>
        </div>
    </div>

    <div class="menu-label">MENU PEMILIK</div>

    <a href="dashboard.php">
        <span class="nav-icon">▦</span>
        <span>Dashboard Pemilik</span>
    </a>

    <a href="laporan.php" class="active">
        <span class="nav-icon">📊</span>
        <span>Laporan</span>
    </a>

    <a href="logout.php">
        <span class="nav-icon">↪</span>
        <span>Keluar</span>
    </a>

    <div class="sidebar-footer">
        <strong>Polly Cafe</strong><br>
        Halaman pemantauan khusus Pemilik
    </div>
</aside>

<main class="main">

    <header class="topbar">
        <div>
            <h1>Laporan Polly Cafe</h1>
            <p>Pantau persediaan, pemesanan, penjualan, dan transaksi stok.</p>
        </div>

        <div class="profile">
            <span>👤</span>
            <div>
                <strong><?= h($namaPemilik) ?></strong>
                <small>Pemilik Polly Cafe</small>
            </div>
        </div>
    </header>

    <section class="banner">
        <h2>Pusat Laporan Pemilik ☕</h2>
        <p>
            Lihat informasi operasional Polly Cafe berdasarkan data yang
            tersimpan di sistem. Pilih jenis laporan dan periode yang ingin
            diperiksa.
        </p>
    </section>

    <!-- PILIH JENIS LAPORAN -->
    <section class="report-tabs">

        <a class="report-tab <?= $jenis === 'persediaan' ? 'active' : '' ?>"
           href="?jenis=persediaan&mulai=<?= h($tanggalMulai) ?>&akhir=<?= h($tanggalAkhir) ?>">
            <span>📦</span>
            <strong>Persediaan Bahan</strong>
            <small>Stok dan batas minimum</small>
        </a>

        <a class="report-tab <?= $jenis === 'pemesanan' ? 'active' : '' ?>"
           href="?jenis=pemesanan&mulai=<?= h($tanggalMulai) ?>&akhir=<?= h($tanggalAkhir) ?>">
            <span>🧾</span>
            <strong>Pemesanan</strong>
            <small>Daftar dan status pesanan</small>
        </a>

        <a class="report-tab <?= $jenis === 'penjualan' ? 'active' : '' ?>"
           href="?jenis=penjualan&mulai=<?= h($tanggalMulai) ?>&akhir=<?= h($tanggalAkhir) ?>">
            <span>📈</span>
            <strong>Penjualan</strong>
            <small>Pesanan yang telah selesai</small>
        </a>

        <a class="report-tab <?= $jenis === 'transaksi' ? 'active' : '' ?>"
           href="?jenis=transaksi&mulai=<?= h($tanggalMulai) ?>&akhir=<?= h($tanggalAkhir) ?>">
            <span>🔄</span>
            <strong>Transaksi Stok</strong>
            <small>Bahan masuk dan keluar</small>
        </a>

    </section>

    <!-- FILTER -->
    <section class="panel filter-panel">
        <h2>Filter Periode Laporan</h2>
        <p class="muted">
            Pilih tanggal awal dan akhir untuk melihat data sesuai periode.
            Laporan persediaan menampilkan kondisi stok saat ini.
        </p>

        <form method="GET" class="filter-form">
            <input type="hidden" name="jenis" value="<?= h($jenis) ?>">

            <div class="field">
                <label>Tanggal Mulai</label>
                <input type="date" name="mulai" value="<?= h($tanggalMulai) ?>" required>
            </div>

            <div class="field">
                <label>Tanggal Akhir</label>
                <input type="date" name="akhir" value="<?= h($tanggalAkhir) ?>" required>
            </div>

            <button type="submit" class="btn btn-primary">
                Tampilkan Laporan
            </button>
        </form>
    </section>

    <!-- ISI LAPORAN -->
    <section class="panel">

        <div>
            <h2><?= h($judulLaporan) ?></h2>
            <p class="muted">
                Periode <?= h(date('d/m/Y', strtotime($tanggalMulai))) ?>
                sampai <?= h(date('d/m/Y', strtotime($tanggalAkhir))) ?>
            </p>
        </div>

        <!-- LAPORAN PERSEDIAAN -->
        <?php if ($jenis === 'persediaan'): ?>

            <div class="stats" style="margin-top:20px">
                <div class="stat">
                    <span>Total Jenis Bahan</span>
                    <h3><?= $totalBahan ?></h3>
                </div>
                <div class="stat">
                    <span>Stok Aman</span>
                    <h3><?= $totalAman ?></h3>
                </div>
                <div class="stat">
                    <span>Stok Menipis</span>
                    <h3><?= $totalMenipis ?></h3>
                </div>
                <div class="stat">
                    <span>Periode</span>
                    <h3 style="font-size:15px">Saat ini</h3>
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
                    <?php if ($dataPersediaan): ?>
                        <?php foreach ($dataPersediaan as $i => $item): ?>
                            <?php
                            $menipis = (float)$item['stok'] <= (float)$item['stok_minimum'];
                            ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td><?= h($item['nama']) ?></td>
                                <td><?= h($item['stok']) ?></td>
                                <td><?= h($item['satuan']) ?></td>
                                <td><?= h($item['stok_minimum']) ?></td>
                                <td>
                                    <span class="badge <?= $menipis ? 'menipis' : 'aman' ?>">
                                        <?= $menipis ? 'Stok Menipis' : 'Aman' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="empty">Belum ada data persediaan.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

        <!-- LAPORAN PEMESANAN -->
        <?php if ($jenis === 'pemesanan'): ?>

            <div class="stats" style="margin-top:20px">
                <div class="stat">
                    <span>Total Pesanan</span>
                    <h3><?= count($dataPesanan) ?></h3>
                </div>
                <div class="stat">
                    <span>Menunggu</span>
                    <h3><?= $statusPesanan['PENDING'] ?></h3>
                </div>
                <div class="stat">
                    <span>Diproses</span>
                    <h3><?= $statusPesanan['PROSES'] ?></h3>
                </div>
                <div class="stat">
                    <span>Selesai</span>
                    <h3><?= $statusPesanan['SELESAI'] ?></h3>
                </div>
                <div class="stat">
                    <span>Dibatalkan</span>
                    <h3><?= $statusPesanan['BATAL'] ?></h3>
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
                    <?php if ($dataPesanan): ?>
                        <?php foreach ($dataPesanan as $i => $item): ?>
                            <?php $s = strtoupper($item['status']); ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td><?= h($item['nomor_pesanan']) ?></td>
                                <td><?= h($item['nomor_meja'] ?? '-') ?></td>
                                <td><?= h(formatTanggal($item['tanggal_pesanan'])) ?></td>
                                <td><?= h(rupiahLaporan($item['total_harga'])) ?></td>
                                <td>
                                    <span class="badge <?= strtolower($s) ?>">
                                        <?= h(namaStatus($s)) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="empty">
                                Tidak ada pesanan pada periode ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

        <!-- LAPORAN PENJUALAN -->
        <?php if ($jenis === 'penjualan'): ?>

            <div class="stats" style="margin-top:20px">
                <div class="stat">
                    <span>Pesanan Selesai</span>
                    <h3><?= $jumlahPenjualan ?></h3>
                </div>
                <div class="stat">
                    <span>Total Penjualan</span>
                    <h3 style="font-size:18px">
                        <?= h(rupiahLaporan($totalPenjualan)) ?>
                    </h3>
                </div>
                <div class="stat">
                    <span>Periode Mulai</span>
                    <h3 style="font-size:15px">
                        <?= h(date('d/m/Y', strtotime($tanggalMulai))) ?>
                    </h3>
                </div>
                <div class="stat">
                    <span>Periode Akhir</span>
                    <h3 style="font-size:15px">
                        <?= h(date('d/m/Y', strtotime($tanggalAkhir))) ?>
                    </h3>
                </div>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>NO</th>
                            <th>NOMOR PESANAN</th>
                            <th>TANGGAL</th>
                            <th>TOTAL PENJUALAN</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($dataPenjualan): ?>
                        <?php foreach ($dataPenjualan as $i => $item): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td><?= h($item['nomor_pesanan']) ?></td>
                                <td><?= h(formatTanggal($item['tanggal_pesanan'])) ?></td>
                                <td><?= h(rupiahLaporan($item['total_harga'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td colspan="3"><strong>TOTAL PENJUALAN</strong></td>
                            <td><strong><?= h(rupiahLaporan($totalPenjualan)) ?></strong></td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="empty">
                                Belum ada pesanan selesai pada periode ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

        <!-- LAPORAN TRANSAKSI STOK -->
        <?php if ($jenis === 'transaksi'): ?>

            <div class="stats" style="margin-top:20px">
                <div class="stat">
                    <span>Total Transaksi</span>
                    <h3><?= count($dataTransaksi) ?></h3>
                </div>
                <div class="stat">
                    <span>Total Masuk</span>
                    <h3><?= h($totalMasuk) ?></h3>
                </div>
                <div class="stat">
                    <span>Total Keluar</span>
                    <h3><?= h($totalKeluar) ?></h3>
                </div>
                <div class="stat">
                    <span>Penyesuaian</span>
                    <h3><?= h($totalPenyesuaian) ?></h3>
                </div>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>NO</th>
                            <th>TANGGAL</th>
                            <th>NAMA BAHAN</th>
                            <th>JENIS</th>
                            <th>JUMLAH</th>
                            <th>SATUAN</th>
                            <th>KETERANGAN</th>
                            <th>ID PESANAN</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($dataTransaksi): ?>
                        <?php foreach ($dataTransaksi as $i => $item): ?>
                            <?php $j = strtoupper($item['jenis']); ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td><?= h(formatTanggal($item['tanggal_transaksi'])) ?></td>
                                <td><?= h($item['nama_bahan'] ?? '-') ?></td>
                                <td>
                                    <span class="badge <?= strtolower($j) ?>">
                                        <?= h($j) ?>
                                    </span>
                                </td>
                                <td><?= h($item['jumlah']) ?></td>
                                <td><?= h($item['satuan'] ?? '-') ?></td>
                                <td><?= h($item['keterangan']) ?></td>
                                <td><?= h($item['order_id'] ?? '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="empty">
                                Tidak ada transaksi stok pada periode ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

        <!-- TOMBOL EKSPOR -->
        <div class="actions">
            <a class="btn btn-excel"
               href="?jenis=<?= h($jenis) ?>&mulai=<?= h($tanggalMulai) ?>&akhir=<?= h($tanggalAkhir) ?>&export=excel">
                ↓ Unduh Excel
            </a>

            <button type="button" class="btn btn-print" onclick="window.print()">
                🖨 Cetak / Simpan PDF
            </button>
        </div>

    </section>

    <footer class="footer">
        © <?= date('Y') ?> Polly Cafe | Laporan Pemilik
    </footer>

</main>
</body>
</html>
