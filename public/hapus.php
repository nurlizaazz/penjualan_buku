
<?php
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function aman(mixed $nilai): string
{
    return htmlspecialchars((string) $nilai, ENT_QUOTES, 'UTF-8');
}

$kode = $_GET['kode'] ?? '';

if (
    !is_string($kode) ||
    $kode === '' ||
    mb_strlen($kode) > 20
) {
    http_response_code(400);
    exit('Kode transaksi tidak valid.');
}

$transaksi = null;
$pesan = '';

// Persiapan monitoring DELETE
$mulai = null;
$durasi = 0;

try {
    require_once __DIR__ . '/../koneksi.php';
    require_once __DIR__ . '/../monitor.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // Validasi CSRF
        $token = $_POST['csrf'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf'], $token)
        ) {
            http_response_code(403);

            $pesan = 'Formulir kedaluwarsa. Silakan coba lagi.';

        } else {

            // Mulai pengukuran waktu DELETE
            $mulai = hrtime(true);

            $query = $pdo->prepare(
                'DELETE FROM public.penjualan_buku
                 WHERE kode_penjualan = :kode
                 RETURNING judul_buku, genre_buku,
                           jumlah_terjual, total_harga'
            );

            $query->execute(['kode' => $kode]);

            // Mengambil informasi transaksi yang dihapus
            $dataHapus = $query->fetch(PDO::FETCH_ASSOC);

            // Menghitung durasi DELETE dalam milidetik
            $durasi = (hrtime(true) - $mulai) / 1000000;
            $mulai = null;

            if ($dataHapus !== false) {

                // Membuat keterangan aktivitas
                $keterangan = 'Menghapus transaksi'
                    . ' | Judul: '
                    . ($dataHapus['judul_buku'] ?? '—')
                    . ' | Genre: '
                    . ($dataHapus['genre_buku'] ?? '—')
                    . ' | Jumlah: '
                    . ($dataHapus['jumlah_terjual'] ?? '—')
                    . ' | Total harga: Rp'
                    . number_format(
                        (int) $dataHapus['total_harga'],
                        0,
                        ',',
                        '.'
                    );

                // Simpan aktivitas DELETE berhasil
                catatPerforma(
                    $pdo,
                    'DELETE',
                    $kode,
                    $durasi,
                    'Berhasil',
                    $keterangan
                );

                header('Location: /', true, 303);
                exit;
            }

            // Simpan aktivitas DELETE gagal
            catatPerforma(
                $pdo,
                'DELETE',
                $kode,
                $durasi,
                'Gagal',
                'DELETE gagal: transaksi sudah tidak tersedia'
            );

            $pesan = 'Transaksi sudah tidak tersedia.';
        }
    }

    // Mengambil informasi untuk konfirmasi penghapusan
    $query = $pdo->prepare(
        'SELECT judul_buku
         FROM public.penjualan_buku
         WHERE kode_penjualan = :kode'
    );

    $query->execute(['kode' => $kode]);
    $transaksi = $query->fetch(PDO::FETCH_ASSOC);

    if (!$transaksi && $pesan === '') {

        http_response_code(404);

        $pesan = 'Transaksi tidak ditemukan.';
    }

} catch (PDOException $e) {

    // Catat kegagalan jika query DELETE sudah dicoba
    if ($mulai !== null) {

        $durasi = (hrtime(true) - $mulai) / 1000000;

        if (
            isset($pdo) &&
            $pdo instanceof PDO &&
            function_exists('catatPerforma')
        ) {
            catatPerforma(
                $pdo,
                'DELETE',
                $kode,
                $durasi,
                'Gagal',
                'DELETE gagal: kesalahan database'
            );
        }
    }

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

        <p>
            Periksa kembali transaksi sebelum menghapusnya.
        </p>

        <?php if ($pesan !== ''): ?>

            <p role="alert">
                <?= aman($pesan) ?>
            </p>

        <?php endif; ?>

        <?php if ($transaksi): ?>

            <dl class="rincian-transaksi">

                <dt>Kode transaksi</dt>
                <dd><?= aman($kode) ?></dd>

                <dt>Judul buku</dt>
                <dd>
                    <?= aman($transaksi['judul_buku'] ?? '—') ?>
                </dd>

            </dl>

            <form method="post">

                <input
                    type="hidden"
                    name="csrf"
                    value="<?= aman($_SESSION['csrf']) ?>"
                >

                <div class="aksi-form">

                    <button
                        class="tombol-hapus"
                        type="submit"
                    >
                        Ya, hapus transaksi
                    </button>

                    <a href="/">Batal</a>

                </div>

            </form>

        <?php else: ?>

            <p>
                <a href="/">Kembali ke daftar transaksi</a>
            </p>

        <?php endif; ?>

    </main>

</body>
</html>
