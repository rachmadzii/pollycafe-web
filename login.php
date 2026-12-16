
<?php
session_start();
require_once "config/database.php";

// Membuat tabel admin jika belum tersedia
$pdo->exec("
    CREATE TABLE IF NOT EXISTS admin_users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

// Membuat akun Admin awal jika belum ada
$jumlahAdmin = $pdo->query("SELECT COUNT(*) FROM admin_users")->fetchColumn();

if ($jumlahAdmin == 0) {
    $usernameAwal = "admin";
    $passwordAwal = password_hash("PollyCafe123!", PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        "INSERT INTO admin_users (username, password) VALUES (?, ?)"
    );
    $stmt->execute([$usernameAwal, $passwordAwal]);
}

// Jika Admin sudah login
if (isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit;
}

// Jika Pemilik sudah login
if (isset($_SESSION['owner_id'])) {
    header("Location: owner/dashboard.php");
    exit;
}

$error = "";

// Proses login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $usernameEmail = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // 1. Periksa login Admin melalui tabel admin_users
    $stmt = $pdo->prepare(
        "SELECT * FROM admin_users WHERE username = ? LIMIT 1"
    );
    $stmt->execute([$usernameEmail]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($admin && password_verify($password, $admin['password'])) {

        session_regenerate_id(true);

        unset(
            $_SESSION['owner_id'],
            $_SESSION['owner_nama'],
            $_SESSION['owner_email'],
            $_SESSION['role']
        );

        $_SESSION['admin_id'] = $admin['id'];
        $_SESSION['admin_username'] = $admin['username'];
        $_SESSION['role'] = 'ADMIN';

        header("Location: index.php");
        exit;
    }

    // 2. Jika bukan Admin, periksa akun Pemilik melalui tabel users
    $stmt = $pdo->prepare("
        SELECT id, nama, email, password_hash, role
        FROM users
        WHERE email = ?
        AND role = 'PEMILIK'
        LIMIT 1
    ");

    $stmt->execute([$usernameEmail]);
    $owner = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($owner && password_verify($password, $owner['password_hash'])) {

        session_regenerate_id(true);

        unset(
            $_SESSION['admin_id'],
            $_SESSION['admin_username']
        );

        $_SESSION['owner_id'] = $owner['id'];
        $_SESSION['owner_nama'] = $owner['nama'];
        $_SESSION['owner_email'] = $owner['email'];
        $_SESSION['role'] = 'PEMILIK';

        header("Location: owner/dashboard.php");
        exit;

    } else {
        $error = "Username, email, atau password yang kamu masukkan salah!";
    }
}
?>


<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login Admin | Polly Cafe</title>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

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
        radial-gradient(circle at top left, #e7ddff, transparent 35%),
        linear-gradient(135deg, #eef1ff, #f8f5ff);
}

.login-container {
    width: 100%;
    max-width: 420px;
    background: white;
    padding: 40px;
    border-radius: 22px;
    box-shadow: 0 15px 50px rgba(49, 48, 100, .12);
}

.logo {
    text-align: center;
    margin-bottom: 30px;
}

.logo-icon {
    width: 75px;
    height: 75px;
    margin: 0 auto 15px;
    border-radius: 22px;
    display: grid;
    place-items: center;
    font-size: 38px;
    color: white;
    background: linear-gradient(135deg, #344b9c, #7950b5);
}

.logo h1 {
    font-size: 25px;
    color: #30345b;
    font-weight: 800;
}

.logo p {
    color: #9295a9;
    font-size: 11px;
    margin-top: 6px;
    letter-spacing: 1px;
}

.login-title {
    text-align: center;
    margin-bottom: 25px;
}

.login-title h2 {
    font-size: 20px;
    color: #30345b;
    margin-bottom: 8px;
}

.login-title p {
    font-size: 12px;
    color: #9295a9;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #41435e;
    margin-bottom: 9px;
}

.form-group input {
    width: 100%;
    padding: 14px;
    border: 1px solid #e5e4ef;
    border-radius: 10px;
    outline: none;
    font-size: 13px;
    font-family: inherit;
}

.form-group input:focus {
    border-color: #7655b9;
    box-shadow: 0 0 0 3px rgba(118,85,185,.1);
}

.password-wrap {
    position: relative;
}

.password-wrap input {
    padding-right: 75px;
}

.show-password {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: #7655b9;
    cursor: pointer;
    font-size: 11px;
    font-weight: 600;
}

.btn-login {
    width: 100%;
    border: none;
    padding: 15px;
    border-radius: 10px;
    color: white;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    background: linear-gradient(110deg, #344b9c, #7950b5);
    transition: .3s;
}

.btn-login:hover {
    opacity: .9;
    transform: translateY(-2px);
}

.error {
    background: #fff0ef;
    color: #c0392b;
    padding: 12px;
    border-radius: 9px;
    font-size: 11px;
    margin-bottom: 18px;
    text-align: center;
}

.footer {
    text-align: center;
    color: #a0a2b2;
    font-size: 10px;
    margin-top: 25px;
}

@media(max-width: 480px) {
    .login-container {
        padding: 28px 22px;
    }
}
</style>
</head>

<body>

<div class="login-container">

    <div class="logo">
        <div class="logo-icon">☕</div>
        <h1>Polly Cafe</h1>
        <p>MANAGEMENT SYSTEM</p>
    </div>

    <div class="login-title">
        <h2>Login Polly Cafe</h2>
        <p>Silakan masuk sebagai Admin atau Pemilik Cafe</p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    
<form method="POST" action="">

    <div class="form-group">
        <label>Username Admin / Email Pemilik</label>
        <input
            type="text"
            name="username"
            placeholder="Masukkan username atau email"
            required
            autocomplete="username"
        >
    </div>

    <div class="form-group">
        <label>Password</label>

        <div class="password-wrap">
            <input
                type="password"
                name="password"
                id="password"
                placeholder="Masukkan password"
                required
                autocomplete="current-password"
            >

            <button
                type="button"
                class="show-password"
                onclick="togglePassword()"
            >
                Lihat
            </button>
        </div>
    </div>

    <div style="
        text-align:right;
        margin-top:-8px;
        margin-bottom:20px;
        font-size:11px;
    ">
        <a href="forget_password.php"
           style="
               color:#7655b9;
               text-decoration:none;
               font-weight:600;
           ">
            Lupa Password?
        </a>
    </div>

    <button type="submit" class="btn-login">
        LOGIN
    </button>

</form>


    <div class="footer">
        © <?= date('Y') ?> Polly Cafe<br>
        Sistem Informasi Manajemen Stok Bahan Baku
    </div>

</div>

<script>
function togglePassword() {
    const password = document.getElementById("password");
    const button = document.querySelector(".show-password");

    if (password.type === "password") {
        password.type = "text";
        button.textContent = "Sembunyikan";
    } else {
        password.type = "password";
        button.textContent = "Lihat";
    }
}
</script>

</body>
</html>
