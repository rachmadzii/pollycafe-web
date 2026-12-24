
<?php
require_once "config/database.php";

// Mengambil data meja dari database
$stmt = $pdo->query("
    SELECT id, nomor_meja, qr_token
    FROM tables
    ORDER BY id ASC
");

$meja = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Gunakan alamat situs yang sedang membuka halaman QR agar tidak tetap
// mengarah ke IP lokal lama saat aplikasi dibuka dari hosting atau IP lain.
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    ? 'https'
    : 'http';
$host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
$projectDirectory = rtrim(
    str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/qr_meja.php')),
    '/'
);
$baseUrl = $scheme . '://' . $host
    . $projectDirectory . '/pelanggan/index.php?token=';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Code Meja | Polly Cafe</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f5fb;
            margin: 0;
            padding: 25px;
            color: #26345f;
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
        }

        .header h1 {
            color: #34458b;
        }

        .qr-container {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            max-width: 1000px;
            margin: auto;
        }

        .qr-card {
            background: white;
            border-radius: 14px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
            border: 1px solid #e2e5f2;
            page-break-inside: avoid;
        }

        .qr-card h2 {
            color: #4657a2;
        }

        .qr-card img {
            width: 180px;
            height: 180px;
        }

        .qr-card p {
            font-size: 12px;
            color: #666;
            overflow-wrap: anywhere;
        }

        .print-button {
            display: block;
            margin: 0 auto 25px;
            padding: 12px 25px;
            background: #4657a2;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 15px;
        }

        @media print {
            .print-button {
                display: none;
            }
        }

        @media (max-width: 700px) {
            .qr-container {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>

<body>

<div class="header">
    <h1>POLLY CAFE</h1>
    <p>QR Code Pemesanan Berdasarkan Nomor Meja</p>
</div>

<button class="print-button" onclick="window.print()">
    Cetak QR Code
</button>

<div class="qr-container">

<?php foreach ($meja as $m): ?>

    <?php
    if (empty($m['qr_token'])) {
        continue;
    }

    // Membuat URL pemesanan berdasarkan token meja
    $url = $baseUrl . urlencode($m['qr_token']);

    // Membuat gambar QR Code
    $qrImage = "https://api.qrserver.com/v1/create-qr-code/?size=300x300&data="
             . urlencode($url);
    ?>

    <div class="qr-card">

        <h2>MEJA <?= htmlspecialchars($m['nomor_meja']) ?></h2>

        <img
            src="<?= htmlspecialchars($qrImage) ?>"
            alt="QR Code Meja <?= htmlspecialchars($m['nomor_meja']) ?>"
        >

        <p>Scan untuk melihat menu dan memesan</p>
        <p>Polly Cafe</p>

    </div>

<?php endforeach; ?>

</div>

</body>
</html>
