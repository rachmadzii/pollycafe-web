
<?php
session_start();

// Hapus sesi Pemilik
unset(
    $_SESSION['owner_id'],
    $_SESSION['owner_nama'],
    $_SESSION['owner_email'],
    $_SESSION['role']
);

// Hapus sesi login
session_regenerate_id(true);

// Kembali ke halaman login
header("Location: ../login.php");
exit;
?>
