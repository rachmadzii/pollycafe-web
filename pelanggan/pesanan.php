
<?php
require_once __DIR__ . '/helper.php';

// Mengambil token dari URL atau session
$token = trim($_GET['token'] ?? $_SESSION['qr_token'] ?? '');

if ($token === '') {
    exit('QR Token tidak ditemukan. Silakan scan QR Code meja Polly Cafe.');
}

// Memastikan meja masih valid
$meja = ambil_meja($pdo);

// Mengambil ID pesanan terakhir
$orderId = (int)($_SESSION['pesanan_terakhir'] ?? 0);

if ($orderId <= 0) {
    exit('Belum ada pesanan. Silakan lakukan pemesanan terlebih dahulu.');
}

// Mengambil data pesanan berdasarkan meja
$stmt = $pdo->prepare("
    SELECT id, nomor_pesanan, status, total_harga, created_at
    FROM orders
    WHERE id = ? AND table_id = ?
    LIMIT 1
");

$stmt->execute([$orderId, (int)$meja['id']]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    exit('Data pesanan tidak ditemukan untuk meja ini.');
}

// Mengambil detail pesanan
$detail = $pdo->prepare("
    SELECT oi.jumlah, oi.harga_satuan, m.nama
    FROM order_items oi
    JOIN menu m ON m.id = oi.menu_id
    WHERE oi.order_id = ?
");

$detail->execute([$orderId]);
$items = $detail->fetchAll(PDO::FETCH_ASSOC);

// Status pesanan
$statusText = [
    'PENDING' => 'Menunggu konfirmasi pegawai',
    'PROSES' => 'Pesanan sedang disiapkan',
    'SELESAI' => 'Pesanan selesai',
    'BATAL' => 'Pesanan dibatalkan'
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="15">

<title>Status Pesanan | Polly Cafe</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f7f5fb;
    color: #302b3c;
    font-family: Arial, sans-serif;
}

main {
    max-width: 700px;
    margin: 35px auto;
    padding: 0 16px;
}

.panel {
    background: white;
    padding: 24px;
    border-radius: 16px;
    box-shadow: 0 5px 20px #29204a0b;
}

.status {
    padding: 13px;
    border-radius: 10px;
    background: #eee9ff;
    color: #59439a;
    font-weight: bold;
    margin: 18px 0;
}

.line {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid #eee;
}

.btn {
    display: inline-block;
    background: #344b9c;
    color: white;
    text-decoration: none;
    padding: 12px 16px;
    border-radius: 9px;
    margin-top: 18px;
    font-weight: bold;
}
</style>
</head>

<body>

<main>
<div class="panel">

<h1>☕ Pesanan Diterima</h1>

<p>Terima kasih telah memesan di Polly Cafe.</p>

<p>Nomor Pesanan:
<strong><?= h($order['nomor_pesanan']) ?></strong>
</p>

<p>Meja:
<strong><?= h($meja['nomor_meja']) ?></strong>
</p>

<div class="status">
Status: <?= h($statusText[$order['status']] ?? $order['status']) ?>
</div>

<h3>Rincian Pesanan</h3>

<?php foreach ($items as $item): ?>

<div class="line">
    <span>
        <?= h($item['nama']) ?>
        × <?= (int)$item['jumlah'] ?>
    </span>

    <strong>
        <?= rupiah((float)$item['harga_satuan'] * (int)$item['jumlah']) ?>
    </strong>
</div>

<?php endforeach; ?>

<div class="line">
    <strong>Total</strong>
    <strong><?= rupiah($order['total_harga']) ?></strong>
</div>

<p style="color:#888;font-size:12px">
Halaman diperbarui otomatis setiap 15 detik.
</p>

<a class="btn"
href="<?= h(url_pelanggan('index.php')) ?>">
Kembali ke Menu
</a>

</div>
</main>

</body>
</html>
