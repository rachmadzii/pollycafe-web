
<?php
// Helper halaman pelanggan Polly Cafe

// Pengaturan session agar lebih konsisten di berbagai browser HP
if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => false, // Karena Polly Cafe masih menggunakan HTTP lokal
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// Catat error PHP ke log Apache, bukan menampilkan detail ke pelanggan
ini_set('log_errors', '1');
ini_set('display_errors', '0');

require_once __DIR__ . '/../config/database.php';

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka) {
    return 'Rp ' . number_format(
        (float)$angka,
        0,
        ',',
        '.'
    );
}

function csrf_token() {
    if (empty($_SESSION['csrf_pelanggan'])) {
        $_SESSION['csrf_pelanggan'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_pelanggan'];
}

function cek_csrf() {
    return isset(
        $_POST['csrf_token'],
        $_SESSION['csrf_pelanggan']
    ) && hash_equals(
        $_SESSION['csrf_pelanggan'],
        $_POST['csrf_token']
    );
}

// Mengambil data meja berdasarkan QR Token
function ambil_meja(PDO $pdo) {

    $token = trim(
        $_GET['token'] ?? $_SESSION['qr_token'] ?? ''
    );

    if ($token === '') {
        http_response_code(400);
        exit('QR Token tidak ditemukan. Silakan scan QR Code meja Polly Cafe.');
    }

    $stmt = $pdo->prepare("
        SELECT id, nomor_meja, qr_token, status
        FROM `tables`
        WHERE qr_token = ?
        LIMIT 1
    ");

    $stmt->execute([$token]);

    $meja = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$meja) {
        http_response_code(404);
        exit('QR Code tidak valid atau meja tidak ditemukan.');
    }

    if (strtoupper(trim($meja['status'] ?? '')) !== 'AKTIF') {
        http_response_code(403);
        exit('Meja ini sedang tidak aktif. Silakan hubungi pegawai Polly Cafe.');
    }

    $_SESSION['table_id'] = (int)$meja['id'];
    $_SESSION['nomor_meja'] = $meja['nomor_meja'];
    $_SESSION['qr_token'] = $meja['qr_token'];

    return $meja;
}

// Membuat URL halaman pelanggan dengan token meja
function url_pelanggan($halaman, $token = null) {

    $token = $token ?? ($_SESSION['qr_token'] ?? '');

    return $halaman . '?token=' . urlencode($token);
}
