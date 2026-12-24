<?php
// Sesuaikan konfigurasi ini dengan MySQL di komputer Anda.
$host = 'localhost';
$db   = 'db_kasir';
$user = 'root';
$pass = ''; // Default XAMPP biasanya kosong.

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$db};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    exit('Koneksi database gagal. Periksa config.php dan pastikan MySQL aktif.');
}
