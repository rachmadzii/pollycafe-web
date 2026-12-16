<?php
require_once __DIR__ . '/helper.php';
$meja = ambil_meja($pdo);
if (!isset($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) $_SESSION['keranjang'] = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!cek_csrf()) exit('Permintaan tidak valid. Muat ulang halaman dan coba lagi.');
    $aksi = $_POST['aksi'] ?? '';
    $id = (int)($_POST['menu_id'] ?? 0);

    if ($aksi === 'tambah' && $id > 0) {
        $stmt = $pdo->prepare("SELECT id, tersedia FROM menu WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $menu = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($menu && (int)$menu['tersedia'] === 1) {
            $_SESSION['keranjang'][$id] = min(99, (int)($_SESSION['keranjang'][$id] ?? 0) + 1);
        }
    } elseif ($aksi === 'ubah') {
        foreach (($_POST['jumlah'] ?? []) as $menuId => $jumlah) {
            $menuId = (int)$menuId; $jumlah = (int)$jumlah;
            if ($jumlah <= 0) unset($_SESSION['keranjang'][$menuId]);
            else $_SESSION['keranjang'][$menuId] = min(99, $jumlah);
        }
    } elseif ($aksi === 'hapus' && $id > 0) {
        unset($_SESSION['keranjang'][$id]);
    }
    header('Location: keranjang.php?token=' . urlencode($meja['qr_token']));
    exit;
}

$items = []; $total = 0;
if ($_SESSION['keranjang']) {
    $ids = array_map('intval', array_keys($_SESSION['keranjang']));
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id,nama,harga,gambar,tersedia FROM menu WHERE id IN ($marks)");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $jumlah = (int)$_SESSION['keranjang'][$m['id']];
        $subtotal = (float)$m['harga'] * $jumlah;
        $m['jumlah'] = $jumlah; $m['subtotal'] = $subtotal;
        $items[] = $m; $total += $subtotal;
    }
}
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Keranjang | Polly Cafe</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f7f5fb;color:#302b3c;font-family:Arial,sans-serif}main{max-width:850px;margin:35px auto;padding:0 16px}.panel{background:white;padding:22px;border-radius:16px;box-shadow:0 5px 20px #29204a0b}h1{font-size:23px}.item{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:15px 0;border-bottom:1px solid #eee}.item input{width:65px;padding:8px;border:1px solid #ddd;border-radius:7px}.btn{display:inline-block;border:0;border-radius:9px;padding:11px 15px;background:#344b9c;color:white;text-decoration:none;cursor:pointer;font-weight:bold}.secondary{background:#eee;color:#443b5b}.danger{background:#fff0f1;color:#c43e4b}.total{display:flex;justify-content:space-between;font-size:18px;font-weight:bold;padding:20px 0}
</style></head><body><main><div class="panel">
<h1>🛒 Keranjang Pesanan</h1><p>Meja <?= h($meja['nomor_meja']) ?></p>
<?php if (!$items): ?><p>Keranjang masih kosong.</p><a class="btn" href="<?= h(url_pelanggan('index.php')) ?>">Lihat Menu</a>
<?php else: ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="aksi" value="ubah">
<?php foreach ($items as $item): ?>
<div class="item"><div><strong><?= h($item['nama']) ?></strong><br><small><?= rupiah($item['harga']) ?> × <?= $item['jumlah'] ?></small><br><strong><?= rupiah($item['subtotal']) ?></strong><?php if (!(int)$item['tersedia']): ?><br><span style="color:#c43e4b">Menu ini sudah habis, hapus dari keranjang.</span><?php endif; ?></div>
<div><input type="number" min="0" max="99" name="jumlah[<?= (int)$item['id'] ?>]" value="<?= (int)$item['jumlah'] ?>"></div></div>
<?php endforeach; ?>
<input type="hidden" name="aksi" value="ubah"><button class="btn secondary" type="submit">Perbarui Jumlah</button>
</form>
<div class="total"><span>Total</span><span><?= rupiah($total) ?></span></div>
<a class="btn" href="<?= h(url_pelanggan('checkout.php')) ?>">Lanjut Checkout</a>
<a class="btn secondary" href="<?= h(url_pelanggan('index.php')) ?>">Tambah Menu</a>
<?php endif; ?>
</div></main></body></html>
