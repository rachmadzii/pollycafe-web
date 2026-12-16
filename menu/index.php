<?php
require_once "../config/database.php";

$pesan = "";
$editMenu = null;
$folder = __DIR__ . "/../uploads/menu/";

$kategoriDiizinkan = [
    'Makanan',
    'Minuman',
    'Snack',
    'Salad',
    'Pasta',
    'Croissant'
];

// Membuat folder upload jika belum tersedia
if (!is_dir($folder)) {
    mkdir($folder, 0777, true);
}

// Fungsi upload foto menu
function uploadFotoMenu($file, $folder, &$pesan)
{
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $pesan = "Gagal mengunggah foto.";
        return false;
    }

    $ekstensiDiizinkan = ['jpg', 'jpeg', 'png', 'webp'];
    $ekstensi = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ekstensi, $ekstensiDiizinkan)) {
        $pesan = "Format foto harus JPG, JPEG, PNG, atau WEBP.";
        return false;
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        $pesan = "Ukuran foto maksimal 5 MB.";
        return false;
    }

    $namaFile = uniqid('menu_', true) . '.' . $ekstensi;

    if (!move_uploaded_file($file['tmp_name'], $folder . $namaFile)) {
        $pesan = "Foto gagal disimpan.";
        return false;
    }

    return $namaFile;
}

// Tambah menu
if (isset($_POST['tambah'])) {
    $nama = trim($_POST['nama'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $harga = $_POST['harga'] ?? 0;
    $kategori = $_POST['kategori'] ?? '';
    $tersedia = isset($_POST['tersedia']) ? 1 : 0;

    if ($nama === '' || !is_numeric($harga) || $harga < 0 || !in_array($kategori, $kategoriDiizinkan)) {
        $pesan = "Data menu tidak valid.";
    } else {
        $foto = uploadFotoMenu($_FILES['gambar'] ?? null, $folder, $pesan);

        if ($foto !== false) {
            $stmt = $pdo->prepare("
                INSERT INTO menu (nama, deskripsi, harga, gambar, kategori, tersedia)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $nama,
                $deskripsi,
                $harga,
                $foto,
                $kategori,
                $tersedia
            ]);

            header("Location: index.php?status=tambah");
            exit;
        }
    }
}

// Ambil data menu untuk diedit
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM menu WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $editMenu = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Update menu
if (isset($_POST['update'])) {
    $id = $_POST['id'];
    $nama = trim($_POST['nama'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $harga = $_POST['harga'] ?? 0;
    $kategori = $_POST['kategori'] ?? '';
    $tersedia = isset($_POST['tersedia']) ? 1 : 0;

    if ($nama === '' || !is_numeric($harga) || $harga < 0 || !in_array($kategori, $kategoriDiizinkan)) {
        $pesan = "Data menu tidak valid.";
    } else {
        $fotoBaru = uploadFotoMenu($_FILES['gambar'] ?? null, $folder, $pesan);

        if ($fotoBaru !== false) {
            if ($fotoBaru) {
                $stmt = $pdo->prepare("
                    UPDATE menu
                    SET nama = ?, deskripsi = ?, harga = ?, gambar = ?, kategori = ?, tersedia = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $nama,
                    $deskripsi,
                    $harga,
                    $fotoBaru,
                    $kategori,
                    $tersedia,
                    $id
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE menu
                    SET nama = ?, deskripsi = ?, harga = ?, kategori = ?, tersedia = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $nama,
                    $deskripsi,
                    $harga,
                    $kategori,
                    $tersedia,
                    $id
                ]);
            }

            header("Location: index.php?status=update");
            exit;
        }
    }
}

// Hapus menu
if (isset($_GET['hapus'])) {
    $id = $_GET['hapus'];

    $stmt = $pdo->prepare("SELECT gambar FROM menu WHERE id = ?");
    $stmt->execute([$id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($data && !empty($data['gambar'])) {
        $pathFoto = $folder . $data['gambar'];

        if (file_exists($pathFoto)) {
            unlink($pathFoto);
        }
    }

    $stmt = $pdo->prepare("DELETE FROM menu WHERE id = ?");
    $stmt->execute([$id]);

    header("Location: index.php?status=hapus");
    exit;
}

// Pencarian dan filter
$cari = trim($_GET['cari'] ?? '');
$filterKategori = $_GET['kategori'] ?? '';

$sql = "SELECT * FROM menu WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sql .= " AND nama LIKE ?";
    $params[] = "%$cari%";
}

if ($filterKategori !== '' && in_array($filterKategori, $kategoriDiizinkan)) {
    $sql .= " AND kategori = ?";
    $params[] = $filterKategori;
}

$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dataMenu = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistik
$totalMenu = $pdo->query("SELECT COUNT(*) FROM menu")->fetchColumn();
$totalTersedia = $pdo->query("SELECT COUNT(*) FROM menu WHERE tersedia = 1")->fetchColumn();
$totalTidakTersedia = $pdo->query("SELECT COUNT(*) FROM menu WHERE tersedia = 0")->fetchColumn();

$status = $_GET['status'] ?? '';
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manajemen Menu - Polly Cafe</title>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Inter', sans-serif;
}

body {
    background: #f5f6fc;
    color: #252b48;
}

.container {
    padding: 30px;
    margin-left: 250px;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
}

.header h1 {
    font-size: 27px;
    font-weight: 800;
}

.header p {
    color: #858ba3;
    margin-top: 7px;
    font-size: 13px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat {
    background: white;
    padding: 22px;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(40, 50, 100, .05);
}

.stat span {
    color: #858ba3;
    font-size: 13px;
}

.stat h2 {
    margin-top: 10px;
    font-size: 27px;
    color: #39458b;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 16px;
    box-shadow: 0 4px 15px rgba(40, 50, 100, .05);
    margin-bottom: 25px;
}

.card h2 {
    font-size: 18px;
    margin-bottom: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group.full {
    grid-column: span 2;
}

label {
    font-size: 13px;
    font-weight: 600;
}

input, textarea, select {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #e1e4f0;
    border-radius: 9px;
    outline: none;
    font-size: 13px;
    background: white;
}

input:focus, textarea:focus, select:focus {
    border-color: #6554b8;
}

textarea {
    resize: vertical;
    min-height: 80px;
}

.checkbox {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: 10px;
    font-size: 13px;
}

.checkbox input {
    width: auto;
}

.btn {
    display: inline-block;
    padding: 11px 18px;
    border: none;
    border-radius: 9px;
    background: linear-gradient(135deg, #34458f, #7550b8);
    color: white;
    font-weight: 600;
    font-size: 13px;
    text-decoration: none;
    cursor: pointer;
}

.btn-secondary {
    background: #e9eaf4;
    color: #454b70;
}

.btn-danger {
    background: #ffe8eb;
    color: #d33c53;
}

.btn-edit {
    background: #e9e9ff;
    color: #5750a8;
}

.actions {
    display: flex;
    gap: 7px;
}

.filter {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.filter input {
    flex: 1;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    background: #f5f5fb;
    color: #737991;
    font-size: 12px;
    text-align: left;
    padding: 14px;
}

td {
    padding: 13px 14px;
    border-bottom: 1px solid #f0f0f5;
    font-size: 12px;
    vertical-align: middle;
}

.foto {
    width: 55px;
    height: 50px;
    object-fit: cover;
    border-radius: 8px;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    background: #eeedff;
    color: #6554b8;
}

.tersedia {
    background: #e5f8ef;
    color: #218653;
}

.habis {
    background: #ffe9eb;
    color: #d33c53;
}

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    background: #e5f8ef;
    color: #218653;
    font-size: 13px;
}

.alert-error {
    background: #ffe9eb;
    color: #d33c53;
}

@media(max-width: 900px) {
    .container {
        margin-left: 0;
        padding: 18px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: span 1;
    }

    .filter {
        flex-direction: column;
    }

    .card {
        overflow-x: auto;
    }

    table {
        min-width: 750px;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="header">
        <div>
            <h1>Manajemen Menu</h1>
            <p>Kelola daftar makanan dan minuman Polly Cafe</p>
        </div>
    </div>

    <?php if ($pesan): ?>
        <div class="alert alert-error">
            <?= htmlspecialchars($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($status === 'tambah'): ?>
        <div class="alert">Menu berhasil ditambahkan.</div>
    <?php elseif ($status === 'update'): ?>
        <div class="alert">Menu berhasil diperbarui.</div>
    <?php elseif ($status === 'hapus'): ?>
        <div class="alert">Menu berhasil dihapus.</div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat">
            <span>Total Menu</span>
            <h2><?= $totalMenu ?></h2>
        </div>

        <div class="stat">
            <span>Menu Tersedia</span>
            <h2><?= $totalTersedia ?></h2>
        </div>

        <div class="stat">
            <span>Menu Tidak Tersedia</span>
            <h2><?= $totalTidakTersedia ?></h2>
        </div>
    </div>

    <div class="card">
        <h2><?= $editMenu ? 'Edit Menu' : 'Tambah Menu Baru' ?></h2>

        <form method="POST" enctype="multipart/form-data">
            <?php if ($editMenu): ?>
                <input type="hidden" name="id" value="<?= $editMenu['id'] ?>">
            <?php endif; ?>

            <div class="form-grid">

                <div class="form-group">
                    <label>Nama Menu</label>
                    <input type="text" name="nama" required
                        value="<?= htmlspecialchars($editMenu['nama'] ?? '') ?>"
                        placeholder="Masukkan nama menu">
                </div>

                <div class="form-group">
                    <label>Harga</label>
                    <input type="number" name="harga" min="0" required
                        value="<?= htmlspecialchars($editMenu['harga'] ?? '') ?>"
                        placeholder="Masukkan harga">
                </div>

                <div class="form-group">
                    <label>Kategori</label>
                    <select name="kategori" required>
                        <option value="">-- Pilih Kategori --</option>

                        <?php foreach ($kategoriDiizinkan as $kategori): ?>
                            <option value="<?= htmlspecialchars($kategori) ?>"
                                <?= (($editMenu['kategori'] ?? '') === $kategori) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($kategori) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Foto Menu</label>
                    <input type="file" name="gambar" accept=".jpg,.jpeg,.png,.webp">
                    <?php if ($editMenu && !empty($editMenu['gambar'])): ?>
                        <small>Foto saat ini: <?= htmlspecialchars($editMenu['gambar']) ?></small>
                    <?php endif; ?>
                </div>

                <div class="form-group full">
                    <label>Deskripsi</label>
                    <textarea name="deskripsi" placeholder="Masukkan deskripsi menu"><?= htmlspecialchars($editMenu['deskripsi'] ?? '') ?></textarea>
                </div>

            </div>

            <label class="checkbox">
                <input type="checkbox" name="tersedia" value="1"
                    <?= (!$editMenu || $editMenu['tersedia'] == 1) ? 'checked' : '' ?>>
                Menu tersedia
            </label>

            <br>

            <?php if ($editMenu): ?>
                <button type="submit" name="update" class="btn">Simpan Perubahan</button>
                <a href="index.php" class="btn btn-secondary">Batal</a>
            <?php else: ?>
                <button type="submit" name="tambah" class="btn">Tambah Menu</button>
            <?php endif; ?>
        </form>
    </div>

    <div class="card">
        <h2>Daftar Menu Polly Cafe</h2>

        <form method="GET" class="filter">
            <input type="text" name="cari"
                placeholder="Cari nama menu..."
                value="<?= htmlspecialchars($cari) ?>">

            <select name="kategori">
                <option value="">Semua Kategori</option>

                <?php foreach ($kategoriDiizinkan as $kategori): ?>
                    <option value="<?= htmlspecialchars($kategori) ?>"
                        <?= $filterKategori === $kategori ? 'selected' : '' ?>>
                        <?= htmlspecialchars($kategori) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn">Cari</button>
            <a href="index.php" class="btn btn-secondary">Reset</a>
        </form>

        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Foto</th>
                    <th>Nama Menu</th>
                    <th>Kategori</th>
                    <th>Harga</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
                <?php if (count($dataMenu) > 0): ?>
                    <?php $no = 1; ?>
                    <?php foreach ($dataMenu as $menu): ?>
                        <tr>
                            <td><?= $no++ ?></td>

                            <td>
                                <?php if (!empty($menu['gambar']) && file_exists($folder . $menu['gambar'])): ?>
                                    <img class="foto"
                                        src="../uploads/menu/<?= htmlspecialchars($menu['gambar']) ?>"
                                        alt="Foto menu">
                                <?php else: ?>
                                    <span>-</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <strong><?= htmlspecialchars($menu['nama']) ?></strong>
                            </td>

                            <td>
                                <span class="badge">
                                    <?= htmlspecialchars($menu['kategori']) ?>
                                </span>
                            </td>

                            <td>
                                Rp <?= number_format((float)$menu['harga'], 0, ',', '.') ?>
                            </td>

                            <td>
                                <?php if ($menu['tersedia'] == 1): ?>
                                    <span class="badge tersedia">Tersedia</span>
                                <?php else: ?>
                                    <span class="badge habis">Tidak Tersedia</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="actions">
                                    <a href="index.php?edit=<?= $menu['id'] ?>"
                                        class="btn btn-edit">Edit</a>

                                    <a href="index.php?hapus=<?= $menu['id'] ?>"
                                        class="btn btn-danger"
                                        onclick="return confirm('Yakin ingin menghapus menu ini?')">
                                        Hapus
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>
                    <tr>
                        <td colspan="7" style="text-align:center;padding:25px;">
                            Belum ada data menu.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>