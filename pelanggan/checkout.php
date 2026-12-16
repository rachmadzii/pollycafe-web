<?php
require_once __DIR__ . '/helper.php';
$meja = ambil_meja($pdo);
$keranjang = $_SESSION['keranjang'] ?? [];
if (!$keranjang) { header('Location: keranjang.php?token=' . urlencode($meja['qr_token'])); exit; }

$ids = array_map('intval', array_keys($keranjang));
$marks = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare("SELECT id,nama,harga,tersedia FROM menu WHERE id IN ($marks)");
$stmt->execute($ids); $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
$total = 0;
foreach ($items as $m) $total += (float)$m['harga'] * (int)$keranjang[$m['id']];
$adaHabis = false;
foreach ($items as $m) if (!(int)$m['tersedia']) $adaHabis = true;
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Checkout | Polly Cafe</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f7f5fb;color:#302b3c;font-family:Arial,sans-serif}main{max-width:700px;margin:35px auto;padding:0 16px}.panel{background:white;padding:24px;border-radius:16px;box-shadow:0 5px 20px #29204a0b}h1{font-size:23px}.line{display:flex;justify-content:space-between;padding:12px 0;border-bottom:1px solid #eee}.total{font-size:19px;font-weight:bold}.btn{display:inline-block;border:0;border-radius:9px;padding:13px 17px;background:#344b9c;color:white;text-decoration:none;cursor:pointer;font-weight:bold}.warn{background:#fff0df;color:#9b5b17;padding:12px;border-radius:9px;margin:14px 0}
</style></head><body><main><div class="panel">
<h1>Konfirmasi Pesanan</h1><p>Meja: <strong><?= h($meja['nomor_meja']) ?></strong></p>
<?php foreach ($items as $m): ?><div class="line"><span><?= h($m['nama']) ?> × <?= (int)$keranjang[$m['id']] ?></span><strong><?= rupiah((float)$m['harga'] * (int)$keranjang[$m['id']]) ?></strong></div><?php endforeach; ?>
<div class="line total"><span>Total Pembayaran</span><span><?= rupiah($total) ?></span></div>
<?php if ($adaHabis): ?><div class="warn">Ada menu yang sudah habis. Silakan kembali ke keranjang dan hapus menu tersebut.</div><a class="btn" href="<?= h(url_pelanggan('keranjang.php')) ?>">Kembali ke Keranjang</a>
<?php else: ?>
<p>Pastikan pesanan sudah benar sebelum dikirim ke pegawai.</p>
<form method="post" action="proses_pesanan.php?token=<?= urlencode($meja['qr_token']) ?>">
<input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
<button class="btn" type="submit">Kirim Pesanan</button>
<a class="btn" style="background:#eee;color:#443b5b" href="<?= h(url_pelanggan('keranjang.php')) ?>">Kembali</a>
</form>
<?php endif; ?>
</div></main></body></html>
