
<?php
require_once __DIR__ . '/helper.php';

$meja = ambil_meja($pdo);

$kategori = trim($_GET['kategori'] ?? 'Semua');
$cari = trim($_GET['cari'] ?? '');

$kategoriMakanan = ['Salad', 'Pasta', 'Croissant', 'Snack'];
$kategoriDiizinkan = ['Semua', 'Makanan', 'Minuman', 'Salad', 'Pasta', 'Croissant', 'Snack'];

if (!in_array($kategori, $kategoriDiizinkan, true)) {
    $kategori = 'Semua';
}

// Mengambil menu berdasarkan kategori.
$sql = "SELECT id, nama, deskripsi, harga, gambar, kategori, tersedia
        FROM menu
        WHERE tersedia = 1";

$params = [];

if ($kategori === 'Makanan') {
    $sql .= " AND kategori IN ('Salad', 'Pasta', 'Croissant', 'Snack', 'Makanan')";
} elseif ($kategori !== 'Semua') {
    $sql .= " AND kategori = ?";
    $params[] = $kategori;
}

if ($cari !== '') {
    $sql .= " AND (nama LIKE ? OR deskripsi LIKE ?)";
    $params[] = '%' . $cari . '%';
    $params[] = '%' . $cari . '%';
}

$sql .= " ORDER BY nama ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$menus = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Mengelompokkan menu.
$grupMenu = [
    'Salad' => [],
    'Pasta' => [],
    'Croissant' => [],
    'Snack' => [],
    'Lainnya' => [],
    'Minuman' => []
];

foreach ($menus as $menu) {
    $kat = $menu['kategori'] ?? 'Makanan';

    if (in_array($kat, $kategoriMakanan, true)) {
        $grupMenu[$kat][] = $menu;
    } elseif ($kat === 'Minuman') {
        $grupMenu['Minuman'][] = $menu;
    } else {
        $grupMenu['Lainnya'][] = $menu;
    }
}

// Mengurutkan nama menu A-Z.
foreach ($grupMenu as &$daftar) {
    usort($daftar, function ($a, $b) {
        return strcasecmp($a['nama'], $b['nama']);
    });
}
unset($daftar);

$jumlahKeranjang = array_sum($_SESSION['keranjang'] ?? []);

function tampilkanKartuMenu($menu, $meja) {
?>
    <article class="menu-card">

        <div class="menu-image-wrap">
            <?php if (!empty($menu['gambar'])): ?>
                <img
                    class="menu-image"
                    src="../uploads/menu/<?= h(basename($menu['gambar'])) ?>"
                    alt="<?= h($menu['nama']) ?>"
                    loading="lazy"
                >
            <?php else: ?>
                <div class="no-image">☕</div>
            <?php endif; ?>

            <span class="menu-category">
                <?= h($menu['kategori'] ?? 'Menu') ?>
            </span>
        </div>

        <div class="menu-content">

            <h3><?= h($menu['nama']) ?></h3>

            <p class="menu-description">
                <?= h($menu['deskripsi'] ?: 'Menu spesial pilihan Polly Cafe.') ?>
            </p>

            <div class="menu-bottom">

                <div class="menu-price">
                    <?= rupiah($menu['harga']) ?>
                </div>

                <form method="post"
                      action="keranjang.php?token=<?= urlencode($meja['qr_token']) ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= h(csrf_token()) ?>">

                    <input type="hidden" name="aksi" value="tambah">

                    <input type="hidden"
                           name="menu_id"
                           value="<?= (int)$menu['id'] ?>">

                    <button class="btn-add" type="submit" aria-label="Tambah <?= h($menu['nama']) ?>">
                        +
                    </button>

                </form>

            </div>

        </div>
    </article>
<?php
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Menu Polly Cafe</title>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --primary: #344b9c;
    --purple: #7651ac;
    --dark: #302b48;
    --muted: #9692a5;
    --cream: #faf8f5;
    --white: #ffffff;
}

body {
    font-family: 'Inter', sans-serif;
    background: #f8f7fb;
    color: var(--dark);
}

a {
    text-decoration: none;
    color: inherit;
}

button, input {
    font-family: inherit;
}

/* HEADER */

.header {
    background: linear-gradient(115deg, #293b83, #6745a5);
    color: white;
    padding: 30px 20px 75px;
    position: relative;
    overflow: hidden;
}

.header::after {
    content: "☕";
    position: absolute;
    right: 10%;
    top: -35px;
    font-size: 180px;
    opacity: .08;
    transform: rotate(-15deg);
}

.header-inner {
    max-width: 1150px;
    margin: auto;
    position: relative;
    z-index: 1;
}

.brand {
    font-size: 27px;
    font-weight: 800;
    letter-spacing: 1px;
}

.brand-subtitle {
    color: #ddd8f5;
    font-size: 11px;
    margin-top: 5px;
    letter-spacing: 2px;
}

.header-welcome {
    margin-top: 35px;
}

.header-welcome h1 {
    font-size: 29px;
    margin-bottom: 10px;
}

.header-welcome p {
    font-size: 13px;
    color: #e5e0fa;
    line-height: 1.7;
}

/* MAIN */

.main {
    max-width: 1150px;
    margin: -42px auto 0;
    padding: 0 20px 50px;
    position: relative;
    z-index: 2;
}

/* TOP INFORMATION */

.top-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    background: white;
    padding: 17px 20px;
    border-radius: 15px;
    box-shadow: 0 7px 25px rgba(45,35,80,.08);
}

.table-info {
    display: flex;
    align-items: center;
    gap: 11px;
    font-size: 13px;
}

.table-icon {
    width: 39px;
    height: 39px;
    background: #eeeafd;
    color: #7651ac;
    display: grid;
    place-items: center;
    border-radius: 11px;
    font-size: 19px;
}

.table-info small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-bottom: 4px;
}

.cart-button {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px 18px;
    background: linear-gradient(110deg, #344b9c, #7651ac);
    color: white;
    border-radius: 11px;
    font-size: 12px;
    font-weight: 700;
    transition: .2s;
}

.cart-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px #7651ac40;
}

/* SEARCH */

.search-area {
    margin-top: 28px;
}

.search-title {
    font-size: 20px;
    font-weight: 800;
    margin-bottom: 7px;
}

.search-subtitle {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 15px;
}

.search-form {
    display: flex;
    gap: 10px;
}

.search-form input {
    flex: 1;
    min-width: 0;
    padding: 14px 17px;
    border: 1px solid #e9e6f0;
    border-radius: 11px;
    background: white;
    outline: none;
    font-size: 12px;
}

.search-form input:focus {
    border-color: var(--purple);
}

.search-form button {
    padding: 0 23px;
    border: none;
    border-radius: 11px;
    color: white;
    background: var(--primary);
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

/* MAIN CATEGORY */

.category-area {
    margin: 25px 0 30px;
}

.category-label {
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 12px;
}

.category-tabs {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.category-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 11px 19px;
    border-radius: 30px;
    background: white;
    border: 1px solid #e9e6f0;
    color: #666176;
    font-size: 12px;
    font-weight: 600;
    transition: .2s;
}

.category-tab:hover,
.category-tab.active {
    background: linear-gradient(110deg, #344b9c, #7651ac);
    color: white;
    border-color: transparent;
}

/* SUBCATEGORY */

.subcategory {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 17px;
}

.subcategory a {
    background: #eeeafd;
    color: #69509d;
    padding: 9px 15px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 600;
}

.subcategory a:hover,
.subcategory a.active {
    background: #7651ac;
    color: white;
}

/* SECTION TITLE */

.menu-section {
    margin-top: 35px;
    scroll-margin-top: 20px;
}

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 17px;
}

.section-heading h2 {
    font-size: 20px;
    font-weight: 800;
}

.section-heading p {
    color: var(--muted);
    font-size: 11px;
    margin-top: 5px;
}

.section-count {
    background: #eeeafd;
    color: #7651ac;
    padding: 8px 12px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

/* SUBCATEGORY TITLE */

.subsection {
    margin-top: 27px;
}

.subsection-heading {
    font-size: 15px;
    font-weight: 800;
    margin-bottom: 13px;
    display: flex;
    align-items: center;
    gap: 9px;
}

.subsection-heading::before {
    content: "";
    width: 4px;
    height: 19px;
    border-radius: 5px;
    background: linear-gradient(#344b9c, #7651ac);
}

/* MENU GRID */

.menu-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
}

.menu-card {
    background: white;
    border-radius: 15px;
    overflow: hidden;
    border: 1px solid #f0edf5;
    box-shadow: 0 5px 18px rgba(45,35,80,.045);
    transition: .25s;
}

.menu-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 25px rgba(45,35,80,.10);
}

.menu-image-wrap {
    height: 180px;
    position: relative;
    background: #f0edf5;
    overflow: hidden;
}

.menu-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: .4s;
}

.menu-card:hover .menu-image {
    transform: scale(1.05);
}

.no-image {
    height: 100%;
    display: grid;
    place-items: center;
    font-size: 45px;
    background: #eeeafd;
}

.menu-category {
    position: absolute;
    bottom: 12px;
    left: 12px;
    padding: 7px 11px;
    background: rgba(255,255,255,.95);
    color: #7651ac;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
}

.menu-content {
    padding: 16px;
}

.menu-content h3 {
    font-size: 14px;
    font-weight: 800;
    line-height: 1.5;
    min-height: 42px;
}

.menu-description {
    color: #9692a5;
    font-size: 10px;
    line-height: 1.7;
    margin-top: 5px;
    min-height: 34px;
}

.menu-bottom {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-top: 17px;
    padding-top: 12px;
    border-top: 1px solid #f0eef4;
}

.menu-price {
    font-size: 13px;
    color: #6650a0;
    font-weight: 800;
}

.btn-add {
    width: 37px;
    height: 37px;
    border: none;
    border-radius: 10px;
    color: white;
    background: linear-gradient(110deg, #344b9c, #7651ac);
    font-size: 23px;
    line-height: 1;
    cursor: pointer;
    transition: .2s;
}

.btn-add:hover {
    transform: scale(1.1);
    box-shadow: 0 4px 12px #7651ac50;
}

/* EMPTY */

.empty {
    padding: 45px 20px;
    text-align: center;
    background: white;
    border-radius: 15px;
    margin-top: 25px;
}

.empty-icon {
    font-size: 40px;
    margin-bottom: 12px;
}

.empty h3 {
    font-size: 16px;
    margin-bottom: 8px;
}

.empty p {
    color: var(--muted);
    font-size: 12px;
}

/* FOOTER */

.footer {
    text-align: center;
    padding: 35px 15px;
    color: #9994a7;
    font-size: 10px;
    line-height: 1.8;
}

/* RESPONSIVE */

@media(max-width: 1000px) {
    .menu-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media(max-width: 700px) {
    .header {
        padding: 25px 18px 70px;
    }

    .header-welcome h1 {
        font-size: 23px;
    }

    .header::after {
        right: -25px;
        font-size: 120px;
        top: 0;
    }

    .main {
        padding: 0 13px 35px;
    }

    .menu-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 11px;
    }

    .menu-image-wrap {
        height: 140px;
    }

    .menu-content {
        padding: 11px;
    }

    .menu-content h3 {
        font-size: 12px;
    }

    .menu-description {
        font-size: 9px;
    }

    .menu-price {
        font-size: 11px;
    }

    .btn-add {
        width: 33px;
        height: 33px;
    }

    .section-heading h2 {
        font-size: 17px;
    }

    .search-title {
        font-size: 18px;
    }

    .top-bar {
        padding: 13px;
    }

    .cart-button {
        padding: 11px 13px;
        font-size: 11px;
    }
}

@media(max-width: 370px) {
    .menu-image-wrap {
        height: 115px;
    }

    .category-tab {
        padding: 9px 12px;
        font-size: 10px;
    }
}

</style>
</head>

<body>

<!-- HEADER -->

<header class="header">

    <div class="header-inner">

        <div class="brand">☕ POLLY CAFE</div>

        <div class="brand-subtitle">
            CAFE • FOOD • GOOD MOMENTS
        </div>

        <div class="header-welcome">
            <h1>Good Food, Good Mood! ✨</h1>
            <p>
                Nikmati berbagai pilihan makanan dan minuman favoritmu.
                <br>
                Pilih menu kesukaanmu dan pesan sekarang!
            </p>
        </div>

    </div>

</header>

<main class="main">

    <!-- INFORMASI MEJA DAN KERANJANG -->

    <section class="top-bar">

        <div class="table-info">

            <div class="table-icon">📍</div>

            <div>
                <small>LOKASI PESANAN</small>
                <strong>Meja <?= h($meja['nomor_meja']) ?></strong>
            </div>

        </div>

        <a class="cart-button"
           href="<?= h(url_pelanggan('keranjang.php')) ?>">

            🛒 Keranjang
            (<?= (int)$jumlahKeranjang ?>)

        </a>

    </section>

    <!-- PENCARIAN -->

    <section class="search-area">

        <h2 class="search-title">
            Temukan Menu Favoritmu
        </h2>

        <p class="search-subtitle">
            Pilih berbagai menu spesial yang tersedia di Polly Cafe.
        </p>

        <form class="search-form" method="get">

            <input type="hidden"
                   name="token"
                   value="<?= h($meja['qr_token']) ?>">

            <input type="hidden"
                   name="kategori"
                   value="<?= h($kategori) ?>">

            <input
                type="text"
                name="cari"
                placeholder="🔍 Cari nama makanan atau minuman..."
                value="<?= h($cari) ?>"
            >

            <button type="submit">Cari Menu</button>

        </form>

    </section>

    <!-- KATEGORI UTAMA -->

    <section class="category-area">

        <div class="category-label">
            KATEGORI MENU
        </div>

        <div class="category-tabs">

            <a class="category-tab <?= $kategori === 'Semua' ? 'active' : '' ?>"
               href="?token=<?= urlencode($meja['qr_token']) ?>">
                ✦ Semua Menu
            </a>

            <a class="category-tab <?= $kategori === 'Makanan' || in_array($kategori, $kategoriMakanan, true) ? 'active' : '' ?>"
               href="?token=<?= urlencode($meja['qr_token']) ?>&kategori=Makanan">
                🍽 Makanan
            </a>

            <a class="category-tab <?= $kategori === 'Minuman' ? 'active' : '' ?>"
               href="?token=<?= urlencode($meja['qr_token']) ?>&kategori=Minuman">
                🥤 Minuman
            </a>

        </div>

        <?php if ($kategori === 'Makanan' || $kategori === 'Semua'): ?>

            <div class="subcategory">

                <?php foreach ($kategoriMakanan as $sub): ?>

                    <a class="<?= $kategori === $sub ? 'active' : '' ?>"
                       href="?token=<?= urlencode($meja['qr_token']) ?>&kategori=<?= urlencode($sub) ?><?= $cari !== '' ? '&cari=' . urlencode($cari) : '' ?>">

                        <?= h($sub) ?>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <!-- DAFTAR MENU -->

    <?php if (!$menus): ?>

        <div class="empty">

            <div class="empty-icon">🍽️</div>

            <h3>Menu Belum Ditemukan</h3>

            <p>
                Coba kata kunci lain atau pilih kategori menu lainnya.
            </p>

        </div>

    <?php else: ?>

        <?php if ($kategori === 'Semua' || $kategori === 'Makanan'): ?>

            <!-- KELOMPOK MAKANAN -->

            <?php
            $totalMakanan =
                count($grupMenu['Salad']) +
                count($grupMenu['Pasta']) +
                count($grupMenu['Croissant']) +
                count($grupMenu['Snack']) +
                count($grupMenu['Lainnya']);
            ?>

            <?php if ($totalMakanan > 0): ?>

                <section class="menu-section">

                    <div class="section-heading">

                        <div>
                            <h2>🍽 Makanan</h2>
                            <p>Berbagai pilihan makanan spesial Polly Cafe.</p>
                        </div>

                        <span class="section-count">
                            <?= $totalMakanan ?> Menu
                        </span>

                    </div>

                    <?php foreach ($kategoriMakanan as $sub): ?>

                        <?php if (count($grupMenu[$sub]) > 0): ?>

                            <div class="subsection">

                                <h3 class="subsection-heading">
                                    <?= h($sub) ?>
                                </h3>

                                <div class="menu-grid">

                                    <?php foreach ($grupMenu[$sub] as $menu): ?>

                                        <?php tampilkanKartuMenu($menu, $meja); ?>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        <?php endif; ?>

                    <?php endforeach; ?>

                    <?php if (count($grupMenu['Lainnya']) > 0): ?>

                        <div class="subsection">

                            <h3 class="subsection-heading">
                                Menu Lainnya
                            </h3>

                            <div class="menu-grid">

                                <?php foreach ($grupMenu['Lainnya'] as $menu): ?>

                                    <?php tampilkanKartuMenu($menu, $meja); ?>

                                <?php endforeach; ?>

                            </div>

                        </div>

                    <?php endif; ?>

                </section>

            <?php endif; ?>

        <?php endif; ?>

        <?php if ($kategori === 'Semua' || $kategori === 'Minuman'): ?>

            <!-- KELOMPOK MINUMAN -->

            <?php if (count($grupMenu['Minuman']) > 0): ?>

                <section class="menu-section">

                    <div class="section-heading">

                        <div>
                            <h2>🥤 Minuman</h2>
                            <p>Segarkan harimu dengan minuman favorit.</p>
                        </div>

                        <span class="section-count">
                            <?= count($grupMenu['Minuman']) ?> Menu
                        </span>

                    </div>

                    <div class="menu-grid">

                        <?php foreach ($grupMenu['Minuman'] as $menu): ?>

                            <?php tampilkanKartuMenu($menu, $meja); ?>

                        <?php endforeach; ?>

                    </div>

                </section>

            <?php endif; ?>

        <?php endif; ?>

        <?php if (in_array($kategori, $kategoriMakanan, true)): ?>

            <!-- FILTER SUBKATEGORI -->

            <section class="menu-section">

                <div class="section-heading">

                    <div>
                        <h2><?= h($kategori) ?></h2>
                        <p>Menu <?= h($kategori) ?> Polly Cafe.</p>
                    </div>

                    <span class="section-count">
                        <?= count($menus) ?> Menu
                    </span>

                </div>

                <div class="menu-grid">

                    <?php foreach ($menus as $menu): ?>

                        <?php tampilkanKartuMenu($menu, $meja); ?>

                    <?php endforeach; ?>

                </div>

            </section>

        <?php endif; ?>

    <?php endif; ?>

    <!-- FOOTER -->

    <footer class="footer">

        <strong>☕ POLLY CAFE</strong>

        <br>

        Thank you for choosing Polly Cafe.

        <br>

        © <?= date('Y') ?> Polly Cafe. All Rights Reserved.

    </footer>

</main>

</body>
</html>
