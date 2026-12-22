
<?php
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function aman(mixed $nilai): string
{
    return htmlspecialchars((string) $nilai, ENT_QUOTES, 'UTF-8');
}

$kode = $_GET['kode'] ?? '';
if (!is_string($kode) || $kode === '' || mb_strlen($kode) > 20) {
    http_response_code(400);
    exit('Kode transaksi tidak valid.');
}

$transaksi = null;
$pesan = '';

try {
    require_once __DIR__ . '/../koneksi.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? '';

        if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
            http_response_code(403);
            $pesan = 'Formulir kedaluwarsa. Silakan coba lagi.';
        } else {
            $query = $pdo->prepare(
                'DELETE FROM public.penjualan_buku WHERE kode_penjualan = :kode'
            );
            $query->execute(['kode' => $kode]);

            if ($query->rowCount() === 1) {
                header('Location: /', true, 303);
                exit;
            }

            $pesan = 'Transaksi sudah tidak tersedia.';
        }
    }

    $query = $pdo->prepare(
        'SELECT judul_buku FROM public.penjualan_buku WHERE kode_penjualan = :kode'
    );
    $query->execute(['kode' => $kode]);
    $transaksi = $query->fetch(PDO::FETCH_ASSOC);

    if (!$transaksi && $pesan === '') {
        http_response_code(404);
        $pesan = 'Transaksi tidak ditemukan.';
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    $pesan = 'Operasi gagal. Cek pesan di Terminal VS Code.';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hapus transaksi | Ruang Buku</title>
    <link rel="stylesheet" href="/style.css?v=3">
</head>
<body class="halaman-form">
    <main class="kartu-form">
        <h1>Hapus transaksi</h1>
        <p>Periksa kembali transaksi sebelum menghapusnya.</p>

        <?php if ($pesan !== ''): ?>
            <p role="alert"><?= aman($pesan) ?></p>
        <?php endif; ?>

        <?php if ($transaksi): ?>
            <dl class="rincian-transaksi">
                <dt>Kode transaksi</dt>
                <dd><?= aman($kode) ?></dd>
                <dt>Judul buku</dt>
                <dd><?= aman($transaksi['judul_buku'] ?? '—') ?></dd>
            </dl>

            <form method="post">
                <input type="hidden" name="csrf" value="<?= aman($_SESSION['csrf']) ?>">

                <div class="aksi-form">
                    <button class="tombol-hapus" type="submit">Ya, hapus transaksi</button>
                    <a href="/">Batal</a>
                </div>
            </form>
        <?php else: ?>
            <p><a href="/">Kembali ke daftar transaksi</a></p>
        <?php endif; ?>
    </main>
</body>
</html>
