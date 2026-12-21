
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

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

<style>
:root {
    --teal: #073F40;
    --teal-light: #145957;
    --gold: #C5A365;
    --ivory: #F5F2EA;
    --white: #FFFFFF;
    --text: #263C38;
    --muted: #858B82;
    --border: #EAE6DC;
}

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
    padding: 25px;
    background:
        radial-gradient(circle at 10% 10%, rgba(197,163,101,.16), transparent 30%),
        radial-gradient(circle at 90% 90%, rgba(20,89,87,.12), transparent 32%),
        var(--ivory);
}

/* LOGIN CONTAINER */
.login-container {
    width: 100%;
    max-width: 440px;
    background: var(--white);
    padding: 43px 42px 35px;
    border-radius: 22px;
    border: 1px solid rgba(197,163,101,.2);
    box-shadow: 0 20px 65px rgba(7,63,64,.12);
    position: relative;
    overflow: hidden;
    animation: appear .6s ease;
}

.login-container::before {
    content: "";
    position: absolute;
    height: 5px;
    top: 0;
    left: 0;
    right: 0;
    background: linear-gradient(90deg, var(--teal), var(--gold), var(--teal-light));
}

@keyframes appear {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* LOGO */
.logo {
    text-align: center;
    margin-bottom: 31px;
}

.logo-icon {
    width: 76px;
    height: 76px;
    margin: 0 auto 16px;
    border-radius: 22px;
    display: grid;
    place-items: center;
    font-size: 36px;
    color: var(--gold);
    background: linear-gradient(145deg, var(--teal), var(--teal-light));
    box-shadow: 0 9px 22px rgba(7,63,64,.2);
    border: 2px solid rgba(197,163,101,.65);
}

.logo h1 {
    font-family: 'Playfair Display', serif;
    font-size: 30px;
    color: var(--teal);
    font-weight: 700;
    letter-spacing: .3px;
}

.logo p {
    color: var(--gold);
    font-size: 10px;
    font-weight: 700;
    margin-top: 8px;
    letter-spacing: 3px;
}

/* JUDUL */
.login-title {
    text-align: center;
    margin-bottom: 28px;
}

.login-title h2 {
    font-family: 'Playfair Display', serif;
    font-size: 25px;
    color: var(--teal);
    margin-bottom: 9px;
}

.login-title p {
    font-size: 12px;
    color: var(--muted);
    line-height: 1.7;
}

/* FORM */
.form-group {
    margin-bottom: 19px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: var(--text);
    margin-bottom: 9px;
}

.form-group input {
    width: 100%;
    height: 49px;
    padding: 0 15px;
    border: 1px solid var(--border);
    border-radius: 10px;
    outline: none;
    font-size: 13px;
    font-family: inherit;
    color: var(--teal);
    background: #FCFBF8;
    transition: .25s;
}

.form-group input::placeholder {
    color: #A8ACA4;
}

.form-group input:focus {
    border-color: var(--gold);
    background: var(--white);
    box-shadow: 0 0 0 3px rgba(197,163,101,.14);
}

/* PASSWORD */
.password-wrap {
    position: relative;
}

.password-wrap input {
    padding-right: 90px;
}

.show-password {
    position: absolute;
    right: 13px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: var(--teal-light);
    cursor: pointer;
    font-size: 11px;
    font-weight: 700;
}

.show-password:hover {
    color: var(--gold);
}

/* LUPA PASSWORD */
.forgot-password {
    text-align: right;
    margin-top: -7px;
    margin-bottom: 21px;
    font-size: 11px;
}

.forgot-password a {
    color: var(--teal-light);
    text-decoration: none;
    font-weight: 700;
    transition: .2s;
}

.forgot-password a:hover {
    color: var(--gold);
    text-decoration: underline;
}

/* TOMBOL LOGIN */
.btn-login {
    width: 100%;
    border: none;
    padding: 15px;
    border-radius: 10px;
    color: white;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    background: linear-gradient(110deg, var(--teal), var(--teal-light));
    transition: .3s;
    box-shadow: 0 7px 17px rgba(7,63,64,.17);
    letter-spacing: .5px;
}

.btn-login:hover {
    background: linear-gradient(110deg, var(--teal-light), #1C706B);
    transform: translateY(-2px);
    box-shadow: 0 10px 23px rgba(7,63,64,.24);
}

.btn-login:active {
    transform: translateY(0);
}

/* ERROR */
.error {
    background: #FFF2EF;
    color: #B34A3C;
    border: 1px solid #F2D5CE;
    padding: 12px 14px;
    border-radius: 9px;
    font-size: 11px;
    margin-bottom: 18px;
    text-align: center;
    line-height: 1.6;
}

/* FOOTER */
.footer {
    text-align: center;
    color: #999E95;
    font-size: 10px;
    line-height: 1.9;
    margin-top: 27px;
    padding-top: 18px;
    border-top: 1px solid #F0EDE6;
}

.footer::before {
    content: "✦";
    display: block;
    color: var(--gold);
    font-size: 17px;
    margin-bottom: 5px;
}

@media(max-width: 480px) {
    body {
        padding: 16px;
    }

    .login-container {
        padding: 37px 23px 28px;
        border-radius: 18px;
    }

    .logo h1 {
        font-size: 27px;
    }

    .login-title h2 {
        font-size: 23px;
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

        <div class="forgot-password">
            <a href="forget_password.php">Lupa Password?</a>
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
