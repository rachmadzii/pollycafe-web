<?php
require_once __DIR__ . '/helper.php';
$meja = ambil_meja($pdo);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !cek_csrf()) {
    http_response_code(400); exit('Permintaan tidak valid. Silakan ulangi checkout.');
}
$keranjang = $_SESSION['keranjang'] ?? [];
if (!$keranjang) { header('Location: index.php?token=' . urlencode($meja['qr_token'])); exit; }

try {
    $pdo->beginTransaction();

    $ids = array_map('intval', array_keys($keranjang));
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id,nama,harga,tersedia FROM menu WHERE id IN ($marks) FOR UPDATE");
    $stmt->execute($ids);
    $menus = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($menus) !== count($ids)) throw new Exception('Ada menu yang sudah tidak tersedia.');
    $total = 0;
    foreach ($menus as $m) {
        if ((int)$m['tersedia'] !== 1) throw new Exception('Menu "' . $m['nama'] . '" sedang habis. Silakan periksa keranjang.');
        $total += (float)$m['harga'] * (int)$keranjang[$m['id']];
    }

    $nomor = 'PC-' . date('YmdHis') . '-' . random_int(100, 999);
    $stmt = $pdo->prepare("INSERT INTO orders (nomor_pesanan, customer_id, table_id, user_id, status, total_harga) VALUES (?, NULL, ?, NULL, 'PENDING', ?)");
    $stmt->execute([$nomor, (int)$meja['id'], $total]);
    $orderId = (int)$pdo->lastInsertId();

    $insert = $pdo->prepare("INSERT INTO order_items (order_id, menu_id, jumlah, harga_satuan, catatan) VALUES (?, ?, ?, ?, ?)");
    foreach ($menus as $m) {
        $jumlah = (int)$keranjang[$m['id']];
        $insert->execute([$orderId, (int)$m['id'], $jumlah, (float)$m['harga'], null]);
    }

    $pdo->commit();
    unset($_SESSION['keranjang']);
    $_SESSION['pesanan_terakhir'] = $orderId;
    $_SESSION['nomor_pesanan_terakhir'] = $nomor;
    header('Location: pesanan.php?token=' . urlencode($meja['qr_token']));
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    echo '<!DOCTYPE html><html lang="id"><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Pesanan Gagal</title><body style="font-family:Arial;background:#f7f5fb;padding:30px"><div style="background:white;padding:24px;border-radius:14px;max-width:600px;margin:auto"><h2>Pesanan belum berhasil dikirim</h2><p>' . h($e->getMessage()) . '</p><a href="keranjang.php?token=' . h(urlencode($meja['qr_token'])) . '">Kembali ke keranjang</a></div></body></html>';
}
