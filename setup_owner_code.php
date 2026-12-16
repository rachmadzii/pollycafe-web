
<?php
require_once "config/database.php";

// Halaman pengaturan hanya boleh dibuka dari komputer lokal
$ip = $_SERVER['REMOTE_ADDR'] ?? '';

if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit("Akses ditolak.");
}

// Pastikan kode pemilik belum pernah dibuat
$cek = $pdo->query(
    "SELECT id FROM password_reset_settings WHERE id = 1"
)->fetch();

if ($cek) {
    exit("Kode pemilik sudah diatur. Hapus file setup_owner_code.php.");
}

$error = "";
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $kode = trim($_POST['kode'] ?? '');
    $konfirmasi = trim($_POST['konfirmasi'] ?? '');

    if (strlen($kode) < 12) {
        $error = "Kode pemilik minimal 12 karakter.";

    } elseif ($kode !== $konfirmasi) {
        $error = "Konfirmasi kode tidak sama.";

    } else {

        $hash = password_hash($kode, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare(
            "INSERT INTO password_reset_settings
            (id, owner_code_hash)
            VALUES (1, ?)"
        );

        $stmt->execute([$hash]);

        $success = "Kode verifikasi pemilik berhasil dibuat. "
                 . "Sekarang hapus file setup_owner_code.php.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pengaturan Kode Pemilik | Polly Cafe</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: linear-gradient(135deg,#eef1ff,#f8f5ff);
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.container {
    width: 100%;
    max-width: 420px;
    background: white;
    padding: 35px;
    border-radius: 20px;
    box-shadow: 0 10px 40px rgba(49,48,100,.12);
}

h2 {
    text-align: center;
    color: #30345b;
    margin-bottom: 12px;
}

p {
    font-size: 13px;
    color: #777;
    line-height: 1.6;
    margin-bottom: 20px;
    text-align: center;
}

label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 8px;
}

input {
    width: 100%;
    padding: 13px;
    border: 1px solid #ddd;
    border-radius: 9px;
    margin-bottom: 18px;
}

button {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 9px;
    color: white;
    font-weight: bold;
    background: linear-gradient(110deg,#344b9c,#7950b5);
    cursor: pointer;
}

.error, .success {
    padding: 12px;
    border-radius: 8px;
    font-size: 12px;
    margin-bottom: 18px;
}

.error {
    background: #fff0ef;
    color: #c0392b;
}

.success {
    background: #edfff4;
    color: #16834b;
}
</style>
</head>

<body>

<div class="container">

    <h2>Polly Cafe ☕</h2>

    <p>
        Buat kode rahasia yang hanya diketahui
        oleh pemilik Polly Cafe.
    </p>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>

        <div class="success">
            <?= htmlspecialchars($success) ?>
        </div>

    <?php else: ?>

        <form method="POST">

            <label>Kode Verifikasi Pemilik</label>

            <input
                type="password"
                name="kode"
                minlength="12"
                placeholder="Buat kode rahasia"
                required
            >

            <label>Konfirmasi Kode</label>

            <input
                type="password"
                name="konfirmasi"
                minlength="12"
                placeholder="Ulangi kode rahasia"
                required
            >

            <button type="submit">
                SIMPAN KODE PEMILIK
            </button>

        </form>

    <?php endif; ?>

</div>

</body>
</html>
