
<?php
session_start();
require_once "config/database.php";

$error = "";
$success = false;

// Periksa apakah admin sudah lolos verifikasi
$adminId = $_SESSION['reset_admin_id'] ?? null;
$token = $_SESSION['reset_token'] ?? '';
$expires = $_SESSION['reset_expires'] ?? 0;

if (
    !$adminId ||
    !$token ||
    time() > $expires
) {
    unset(
        $_SESSION['reset_admin_id'],
        $_SESSION['reset_token'],
        $_SESSION['reset_expires']
    );

    header("Location: forgot_password.php");
    exit;
}

if (empty($_SESSION['csrf_reset'])) {
    $_SESSION['csrf_reset'] = bin2hex(random_bytes(32));
}

$tokenHash = hash('sha256', $token);

// Memeriksa token di database
function checkResetToken($pdo, $adminId, $tokenHash) {

    $stmt = $pdo->prepare(
        "SELECT id
         FROM password_reset_tokens
         WHERE admin_id = ?
         AND token_hash = ?
         AND expires_at > NOW()
         LIMIT 1"
    );

    $stmt->execute([$adminId, $tokenHash]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$reset = checkResetToken($pdo, $adminId, $tokenHash);

if (!$reset) {

    $error = "Token reset tidak valid atau sudah kedaluwarsa.";

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    if (
        !hash_equals($_SESSION['csrf_reset'], $csrf)
    ) {

        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";

    } elseif (strlen($password) < 8) {

        $error = "Password baru minimal 8 karakter.";

    } elseif ($password !== $confirm) {

        $error = "Konfirmasi password tidak sama.";

    } else {

        try {

            $pdo->beginTransaction();

            // Kunci token saat proses perubahan password
            $stmt = $pdo->prepare(
                "SELECT id
                 FROM password_reset_tokens
                 WHERE admin_id = ?
                 AND token_hash = ?
                 AND expires_at > NOW()
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute([
                $adminId,
                $tokenHash
            ]);

            $valid = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$valid) {

                throw new Exception(
                    "Token tidak valid atau sudah digunakan."
                );
            }

            // Enkripsi password baru
            $newPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Simpan password baru
            $update = $pdo->prepare(
                "UPDATE admin_users
                 SET password = ?
                 WHERE id = ?"
            );

            $update->execute([
                $newPassword,
                $adminId
            ]);

            // Hapus token setelah berhasil digunakan
            $delete = $pdo->prepare(
                "DELETE FROM password_reset_tokens
                 WHERE admin_id = ?"
            );

            $delete->execute([$adminId]);

            $pdo->commit();

            // Hapus sesi reset
            unset(
                $_SESSION['reset_admin_id'],
                $_SESSION['reset_token'],
                $_SESSION['reset_expires'],
                $_SESSION['csrf_reset']
            );

            $success = true;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Reset password error: " . $e->getMessage());

            $error = "Terjadi kesalahan. Silakan coba kembali.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>Reset Password | Polly Cafe</title>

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
    align-items: center;
    justify-content: center;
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

h1 {
    font-size: 25px;
    color: #30345b;
    text-align: center;
    margin-bottom: 10px;
}

.subtitle {
    font-size: 12px;
    color: #9295a9;
    text-align: center;
    margin-bottom: 28px;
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
    margin-bottom: 20px;
    font-family: inherit;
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

.error, .success {
    padding: 13px;
    border-radius: 9px;
    font-size: 12px;
    margin-bottom: 20px;
    line-height: 1.6;
}

.error {
    background: #fff0ef;
    color: #c0392b;
}

.success {
    background: #edfff4;
    color: #16834b;
    text-align: center;
}

.back {
    text-align: center;
    margin-top: 22px;
    font-size: 12px;
}

.back a {
    color: #7655b9;
    text-decoration: none;
    font-weight: 600;
}

</style>

</head>

<body>

<div class="container">

    <h1>Polly Cafe ☕</h1>

    <p class="subtitle">
        BUAT PASSWORD BARU
    </p>

    <?php if ($error !== ''): ?>

        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>

    <?php if ($success): ?>

        <div class="success">
            Password berhasil diubah!
            Silakan login menggunakan password baru.
        </div>

        <div class="back">
            <a href="login.php">Kembali ke Login</a>
        </div>

    <?php elseif ($reset): ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_reset']) ?>"
            >

            <label>Password Baru</label>

            <input
                type="password"
                name="password"
                placeholder="Masukkan password baru"
                minlength="8"
                required
                autocomplete="new-password"
            >

            <label>Konfirmasi Password Baru</label>

            <input
                type="password"
                name="confirm_password"
                placeholder="Ulangi password baru"
                minlength="8"
                required
                autocomplete="new-password"
            >

            <button type="submit">
                SIMPAN PASSWORD BARU
            </button>

        </form>

    <?php else: ?>

        <div class="back">
            <a href="forgot_password.php">
                Minta verifikasi ulang
            </a>
        </div>

    <?php endif; ?>

</div>

</body>
</html>
