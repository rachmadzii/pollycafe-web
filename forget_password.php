
<?php
session_start();
require_once "config/database.php";

$error = "";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $ownerCode = $_POST['owner_code'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {

        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";

    } elseif ($username === '' || $ownerCode === '') {

        $error = "Username dan kode verifikasi wajib diisi.";

    } else {

        try {

            $pdo->beginTransaction();

            // Ambil pengaturan kode pemilik
            $setting = $pdo->query(
                "SELECT owner_code_hash, failed_attempts, locked_until
                 FROM password_reset_settings
                 WHERE id = 1
                 FOR UPDATE"
            )->fetch(PDO::FETCH_ASSOC);

            if (!$setting) {
                throw new Exception("Pengaturan pemilik belum dibuat.");
            }

            // Periksa apakah sedang terkunci
            if (
                !empty($setting['locked_until']) &&
                strtotime($setting['locked_until']) > time()
            ) {

                $pdo->rollBack();

                $error = "Terlalu banyak percobaan. Silakan coba lagi setelah 15 menit.";

            } else {

                // Cari akun admin
                $stmt = $pdo->prepare(
                    "SELECT id, username
                     FROM admin_users
                     WHERE username = ?
                     LIMIT 1"
                );

                $stmt->execute([$username]);

                $admin = $stmt->fetch(PDO::FETCH_ASSOC);

                // Periksa username dan kode pemilik
                $validCode = password_verify(
                    $ownerCode,
                    $setting['owner_code_hash']
                );

                if (!$admin || !$validCode) {

                    $attempts = (int)$setting['failed_attempts'] + 1;

                    $lock = $attempts >= 5
                        ? date('Y-m-d H:i:s', time() + 900)
                        : null;

                    $update = $pdo->prepare(
                        "UPDATE password_reset_settings
                         SET failed_attempts = ?,
                             locked_until = ?
                         WHERE id = 1"
                    );

                    $update->execute([$attempts, $lock]);

                    $pdo->commit();

                    $error = "Username atau kode verifikasi tidak sesuai.";

                } else {

                    // Reset penghitung percobaan gagal
                    $update = $pdo->prepare(
                        "UPDATE password_reset_settings
                         SET failed_attempts = 0,
                             locked_until = NULL
                         WHERE id = 1"
                    );

                    $update->execute();

                    // Hapus token reset lama
                    $delete = $pdo->prepare(
                        "DELETE FROM password_reset_tokens
                         WHERE admin_id = ?"
                    );

                    $delete->execute([$admin['id']]);

                    // Buat token baru
                    $token = bin2hex(random_bytes(32));

                    $tokenHash = hash('sha256', $token);

                    $insert = $pdo->prepare(
                        "INSERT INTO password_reset_tokens
                         (admin_id, token_hash, expires_at)
                         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))"
                    );

                    $insert->execute([
                        $admin['id'],
                        $tokenHash
                    ]);

                    $pdo->commit();

                    // Token disimpan di session agar terikat
                    // dengan sesi browser yang sama
                    session_regenerate_id(true);

                    $_SESSION['reset_admin_id'] = $admin['id'];
                    $_SESSION['reset_token'] = $token;
                    $_SESSION['reset_expires'] = time() + 900;

                    header("Location: reset_password.php");
                    exit;
                }
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Forgot password error: " . $e->getMessage());

            $error = "Terjadi kesalahan. Silakan coba kembali.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Lupa Password | Polly Cafe</title>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', sans-serif;
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px;

    background:
        radial-gradient(circle at top left,#e7ddff,transparent 35%),
        linear-gradient(135deg,#eef1ff,#f8f5ff);
}

.container {
    width: 100%;
    max-width: 420px;
    background: white;
    padding: 40px;
    border-radius: 22px;
    box-shadow: 0 15px 50px rgba(49,48,100,.12);
}

.logo {
    text-align: center;
    margin-bottom: 28px;
}

.logo-icon {
    width: 70px;
    height: 70px;
    margin: auto auto 15px;
    border-radius: 20px;
    display: grid;
    place-items: center;
    font-size: 35px;
    color: white;
    background: linear-gradient(135deg,#344b9c,#7950b5);
}

.logo h1 {
    font-size: 25px;
    color: #30345b;
}

.logo p {
    font-size: 11px;
    color: #9295a9;
    margin-top: 6px;
    letter-spacing: 1px;
}

h2 {
    text-align: center;
    font-size: 20px;
    color: #30345b;
    margin-bottom: 10px;
}

.description {
    font-size: 12px;
    color: #9295a9;
    line-height: 1.7;
    text-align: center;
    margin-bottom: 25px;
}

.form-group {
    margin-bottom: 18px;
}

label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #41435e;
    margin-bottom: 9px;
}

input {
    width: 100%;
    padding: 14px;
    border: 1px solid #e5e4ef;
    border-radius: 10px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
}

input:focus {
    border-color: #7655b9;
    box-shadow: 0 0 0 3px rgba(118,85,185,.1);
}

button {
    width: 100%;
    border: none;
    padding: 15px;
    border-radius: 10px;
    color: white;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    background: linear-gradient(110deg,#344b9c,#7950b5);
}

.error {
    background: #fff0ef;
    color: #c0392b;
    padding: 12px;
    border-radius: 9px;
    font-size: 11px;
    margin-bottom: 18px;
    line-height: 1.6;
}

.back {
    text-align: center;
    margin-top: 24px;
    font-size: 12px;
}

.back a {
    color: #7655b9;
    text-decoration: none;
    font-weight: 600;
}

@media(max-width:480px) {
    .container {
        padding: 28px 22px;
    }
}
</style>

</head>

<body>

<div class="container">

    <div class="logo">
        <div class="logo-icon">☕</div>
        <h1>Polly Cafe</h1>
        <p>MANAGEMENT SYSTEM</p>
    </div>

    <h2>Lupa Password?</h2>

    <p class="description">
        Masukkan username admin dan kode verifikasi
        rahasia dari pemilik Polly Cafe untuk
        mengatur ulang password.
    </p>

    <?php if ($error !== ''): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
        >

        <div class="form-group">

            <label>Username Admin</label>

            <input
                type="text"
                name="username"
                placeholder="Masukkan username"
                required
                autocomplete="username"
            >

        </div>

        <div class="form-group">

            <label>Kode Verifikasi Pemilik</label>

            <input
                type="password"
                name="owner_code"
                placeholder="Masukkan kode pemilik"
                required
                autocomplete="off"
            >

        </div>

        <button type="submit">
            VERIFIKASI AKUN
        </button>

    </form>

    <div class="back">
        <a href="login.php">← Kembali ke Login</a>
    </div>

</div>

</body>
</html>
