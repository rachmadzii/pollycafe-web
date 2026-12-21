
<?php
require_once __DIR__ . '/helper.php';

$meja = ambil_meja($pdo);

if (!isset($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) {
    $_SESSION['keranjang'] = [];
}

// Menyimpan catatan masing-masing menu
if (!isset($_SESSION['catatan_pesanan']) || !is_array($_SESSION['catatan_pesanan'])) {
    $_SESSION['catatan_pesanan'] = [];
}

// ========================================
// PROSES KERANJANG
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!cek_csrf()) {
        exit('Permintaan tidak valid. Muat ulang halaman dan coba lagi.');
    }

    $aksi = $_POST['aksi'] ?? '';
    $id = (int)($_POST['menu_id'] ?? 0);

    // TAMBAH MENU
    if ($aksi === 'tambah' && $id > 0) {

        $stmt = $pdo->prepare("
            SELECT id, tersedia
            FROM menu
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);
        $menu = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($menu && (int)$menu['tersedia'] === 1) {

            $_SESSION['keranjang'][$id] = min(
                99,
                (int)($_SESSION['keranjang'][$id] ?? 0) + 1
            );

            if (!isset($_SESSION['catatan_pesanan'][$id])) {
                $_SESSION['catatan_pesanan'][$id] = '';
            }
        }
    }

    // PERBARUI JUMLAH DAN CATATAN
    elseif ($aksi === 'ubah') {

        foreach (($_POST['jumlah'] ?? []) as $menuId => $jumlah) {

            $menuId = (int)$menuId;
            $jumlah = (int)$jumlah;

            if ($jumlah <= 0) {

                unset($_SESSION['keranjang'][$menuId]);
                unset($_SESSION['catatan_pesanan'][$menuId]);

            } else {

                $_SESSION['keranjang'][$menuId] = min(99, $jumlah);
            }
        }

        // Simpan catatan masing-masing menu
        foreach (($_POST['catatan'] ?? []) as $menuId => $catatan) {

            $menuId = (int)$menuId;

            if (isset($_SESSION['keranjang'][$menuId])) {

                $catatan = trim((string)$catatan);

                // Batasi maksimal 255 karakter
                $_SESSION['catatan_pesanan'][$menuId] = mb_substr(
                    $catatan,
                    0,
                    255
                );
            }
        }
    }

    // HAPUS MENU
    elseif ($aksi === 'hapus' && $id > 0) {

        unset($_SESSION['keranjang'][$id]);
        unset($_SESSION['catatan_pesanan'][$id]);
    }

    header('Location: keranjang.php?token=' . urlencode($meja['qr_token']));
    exit;
}

// ========================================
// MENGAMBIL DATA MENU
// ========================================

$items = [];
$total = 0;

if ($_SESSION['keranjang']) {

    $ids = array_map('intval', array_keys($_SESSION['keranjang']));
    $marks = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("
        SELECT id, nama, harga, gambar, tersedia
        FROM menu
        WHERE id IN ($marks)
    ");

    $stmt->execute($ids);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {

        $jumlah = (int)$_SESSION['keranjang'][$m['id']];
        $subtotal = (float)$m['harga'] * $jumlah;

        $m['jumlah'] = $jumlah;
        $m['subtotal'] = $subtotal;

        $m['catatan'] = $_SESSION['catatan_pesanan'][$m['id']] ?? '';

        $items[] = $m;
        $total += $subtotal;
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Keranjang | Polly Cafe</title>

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
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--ivory);
    color: var(--charcoal);
    font-family: 'DM Sans', sans-serif;
}

main {
    max-width: 850px;
    margin: 35px auto;
    padding: 0 16px;
}

.panel {
    background: white;
    padding: 25px;
    border-radius: 16px;
    border: 1px solid var(--border);
    box-shadow: 0 5px 20px rgba(0,0,0,.04);
}

h1 {
    font-family: 'Playfair Display', serif;
    color: var(--teal);
    font-size: 27px;
    margin: 0 0 8px;
}

.meja {
    color: var(--muted);
    font-size: 13px;
    margin-bottom: 25px;
}

.item {
    padding: 20px 0;
    border-bottom: 1px solid var(--border);
}

.item-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
}

.item-info strong {
    color: var(--teal);
    font-size: 15px;
}

.item-info small {
    display: block;
    color: var(--muted);
    margin-top: 6px;
    font-size: 12px;
}

.item-info .subtotal {
    color: var(--charcoal);
    font-weight: 700;
    margin-top: 8px;
}

.item input[type="number"] {
    width: 75px;
    padding: 10px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-family: inherit;
    font-size: 13px;
}

.catatan-box {
    margin-top: 16px;
}

.catatan-box label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: var(--teal);
    margin-bottom: 8px;
}

.catatan-box textarea {
    width: 100%;
    min-height: 75px;
    resize: vertical;
    padding: 12px;
    border: 1px solid var(--border);
    border-radius: 9px;
    font-family: inherit;
    font-size: 12px;
    outline: none;
    color: var(--charcoal);
    background: #FFFEFC;
}

.catatan-box textarea:focus {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px rgba(197,163,101,.12);
}

.catatan-box textarea::placeholder {
    color: #A5A79F;
}

.catatan-hint {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-top: 6px;
}

.total {
    display: flex;
    justify-content: space-between;
    font-size: 18px;
    font-weight: 800;
    padding: 22px 0;
    color: var(--teal);
}

.btn {
    display: inline-block;
    border: 0;
    border-radius: 9px;
    padding: 12px 17px;
    background: var(--teal);
    color: white;
    text-decoration: none;
    cursor: pointer;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    transition: .2s;
}

.btn:hover {
    background: var(--teal-light);
}

.secondary {
    background: #F0EEE7;
    color: var(--teal);
}

.secondary:hover {
    background: #E6E1D5;
}

.danger {
    background: #FBEAE7;
    color: #B34A40;
}

.danger:hover {
    background: #F5DAD5;
}

.btn-group {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.habis {
    color: #B34A40;
    font-size: 11px;
    margin-top: 8px;
}

.empty {
    text-align: center;
    padding: 35px 10px;
    color: var(--muted);
}

.empty-icon {
    font-size: 40px;
    margin-bottom: 12px;
}

@media(max-width: 600px) {

    main {
        margin: 18px auto;
    }

    .panel {
        padding: 18px;
    }

    h1 {
        font-size: 23px;
    }

    .btn-group {
        flex-direction: column;
    }

    .btn-group .btn {
        text-align: center;
    }
}

</style>

</head>

<body>

<main>

<div class="panel">

    <h1>🛒 Keranjang Pesanan</h1>

    <p class="meja">
        Meja <?= h($meja['nomor_meja']) ?>
    </p>

    <?php if (!$items): ?>

        <div class="empty">
            <div class="empty-icon">🛒</div>
            <strong>Keranjang masih kosong.</strong>
            <p>Silakan pilih menu terlebih dahulu.</p>

            <a class="btn" href="<?= h(url_pelanggan('index.php')) ?>">
                Lihat Menu
            </a>
        </div>

    <?php else: ?>

        <form method="post">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= h(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="aksi"
                value="ubah"
            >

            <?php foreach ($items as $item): ?>

                <div class="item">

                    <div class="item-header">

                        <div class="item-info">

                            <strong>
                                <?= h($item['nama']) ?>
                            </strong>

                            <small>
                                <?= rupiah($item['harga']) ?>
                                × <?= $item['jumlah'] ?>
                            </small>

                            <div class="subtotal">
                                <?= rupiah($item['subtotal']) ?>
                            </div>

                            <?php if (!(int)$item['tersedia']): ?>

                                <div class="habis">
                                    Menu ini sudah habis, hapus dari keranjang.
                                </div>

                            <?php endif; ?>

                        </div>

                        <div>
                            <input
                                type="number"
                                min="0"
                                max="99"
                                name="jumlah[<?= (int)$item['id'] ?>]"
                                value="<?= (int)$item['jumlah'] ?>"
                                aria-label="Jumlah menu"
                            >
                        </div>

                    </div>

                    <!-- CATATAN OPSIONAL -->

                    <div class="catatan-box">

                        <label for="catatan_<?= (int)$item['id'] ?>">
                            📝 Catatan untuk <?= h($item['nama']) ?>
                            (Opsional)
                        </label>

                        <textarea
                            id="catatan_<?= (int)$item['id'] ?>"
                            name="catatan[<?= (int)$item['id'] ?>]"
                            maxlength="255"
                            placeholder="Contoh: Tidak pakai gula, es sedikit, saus dipisah..."
                        ><?= h($item['catatan']) ?></textarea>

                        <small class="catatan-hint">
                            Maksimal 255 karakter. Kosongkan jika tidak ada permintaan khusus.
                        </small>

                    </div>

                </div>

            <?php endforeach; ?>

            <button class="btn secondary" type="submit">
                Perbarui Jumlah dan Catatan
            </button>

        </form>

        <div class="total">
            <span>Total</span>
            <span><?= rupiah($total) ?></span>
        </div>

        <div class="btn-group">

            <a class="btn" href="<?= h(url_pelanggan('checkout.php')) ?>">
                Lanjut Checkout
            </a>

            <a class="btn secondary" href="<?= h(url_pelanggan('index.php')) ?>">
                Tambah Menu
            </a>

        </div>

    <?php endif; ?>

</div>

</main>

</body>
</html>
