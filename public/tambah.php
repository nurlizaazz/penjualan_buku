
<?php
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$kolom = [
    'kode_penjualan'    => ['Kode transaksi', 'text', 20],
    'kode_buku'         => ['Kode buku', 'text', 20],
    'judul_buku'        => ['Judul buku', 'text', 100],
    'genre_buku'        => ['Genre', 'text', 50],
    'jumlah_terjual'    => ['Jumlah terjual', 'number', 1],
    'harga_satuan'      => ['Harga satuan', 'number', 0],
    'tanggal_penjualan' => ['Tanggal penjualan', 'date', null],
];

$data = array_fill_keys(array_keys($kolom), '');
$pesan = '';

// Persiapan monitoring INSERT
$mulai = null;
$durasi = 0;

function aman(string $teks): string
{
    return htmlspecialchars($teks, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($kolom as $nama => [$label, $tipe, $batas]) {
        $nilai = $_POST[$nama] ?? '';
        $data[$nama] = is_string($nilai) ? trim($nilai) : '';
    }

    // Validasi CSRF
    $token = $_POST['csrf'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf'], $token)
    ) {
        $pesan = 'Formulir sudah kedaluwarsa. Silakan coba simpan lagi.';
    }

    // Validasi input
    foreach ($kolom as $nama => [$label, $tipe, $batas]) {

        if ($pesan !== '') {
            break;
        }

        if ($data[$nama] === '') {
            $pesan = "$label wajib diisi.";

        } elseif (
            $tipe === 'text' &&
            mb_strlen($data[$nama]) > $batas
        ) {
            $pesan = "$label maksimal $batas karakter.";

        } elseif (
            $tipe === 'number' &&
            filter_var(
                $data[$nama],
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => $batas,
                        'max_range' => 2147483647
                    ]
                ]
            ) === false
        ) {
            $pesan = "$label harus berupa bilangan bulat antara $batas dan 2147483647.";
        }
    }

    // Validasi tanggal
    $tanggal = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $data['tanggal_penjualan']
    );

    if (
        $pesan === '' &&
        (
            !$tanggal ||
            $tanggal->format('Y-m-d') !== $data['tanggal_penjualan']
        )
    ) {
        $pesan = 'Tanggal penjualan tidak valid.';
    }

    if ($pesan === '') {

        // Menghitung total harga otomatis
        $data['total_harga'] =
            (int) $data['jumlah_terjual'] *
            (int) $data['harga_satuan'];

        try {
            require_once __DIR__ . '/../koneksi.php';
            require_once __DIR__ . '/../monitor.php';

            // Mulai pengukuran waktu INSERT
            $mulai = hrtime(true);

            $query = $pdo->prepare(
                'INSERT INTO public.penjualan_buku
                    (kode_penjualan, kode_buku, judul_buku, genre_buku,
                     jumlah_terjual, harga_satuan, tanggal_penjualan, total_harga)
                 VALUES
                    (:kode_penjualan, :kode_buku, :judul_buku, :genre_buku,
                     :jumlah_terjual, :harga_satuan, :tanggal_penjualan, :total_harga)'
            );

            $query->execute($data);

            // Menghitung durasi INSERT dalam milidetik
            $durasi = (hrtime(true) - $mulai) / 1000000;
            $mulai = null;

            // Membuat keterangan aktivitas
            $keterangan = 'Menambahkan transaksi baru'
                . ' | Judul: ' . $data['judul_buku']
                . ' | Genre: ' . $data['genre_buku']
                . ' | Jumlah: ' . $data['jumlah_terjual']
                . ' | Total harga: Rp'
                . number_format(
                    $data['total_harga'],
                    0,
                    ',',
                    '.'
                );

            // Simpan aktivitas INSERT berhasil
            catatPerforma(
                $pdo,
                'INSERT',
                $data['kode_penjualan'],
                $durasi,
                'Berhasil',
                $keterangan
            );

            header('Location: /', true, 303);
            exit;

        } catch (PDOException $e) {

            // Menghitung durasi apabila INSERT gagal
            if ($mulai !== null) {
                $durasi = (hrtime(true) - $mulai) / 1000000;
            }

            // Menentukan penyebab kegagalan
            $keterangan = $e->getCode() === '23505'
                ? 'INSERT gagal: kode transaksi sudah digunakan'
                : 'INSERT gagal: kesalahan database';

            // Simpan aktivitas INSERT gagal
            if (
                isset($pdo) &&
                $pdo instanceof PDO &&
                function_exists('catatPerforma')
            ) {
                catatPerforma(
                    $pdo,
                    'INSERT',
                    $data['kode_penjualan'],
                    $durasi,
                    'Gagal',
                    $keterangan
                );
            }

            error_log($e->getMessage());

            $pesan = $e->getCode() === '23505'
                ? 'Kode transaksi sudah dipakai. Gunakan kode lain.'
                : 'Transaksi gagal disimpan. Cek pesan di Terminal VS Code.';
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tambah transaksi | Ruang Buku</title>
    <link rel="stylesheet" href="/style.css?v=3">
</head>

<body class="halaman-form">

    <main class="kartu-form">

        <h1>Tambah transaksi</h1>

        <p>
            Isi data penjualan buku.
            Total harga dihitung saat disimpan.
        </p>

        <?php if ($pesan !== ''): ?>

            <p role="alert">
                <?= aman($pesan) ?>
            </p>

        <?php endif; ?>

        <form method="post">

            <input
                type="hidden"
                name="csrf"
                value="<?= aman($_SESSION['csrf']) ?>"
            >

            <?php foreach ($kolom as $nama => [$label, $tipe, $batas]): ?>

                <p>
                    <label for="<?= aman($nama) ?>">
                        <?= aman($label) ?>
                    </label><br>

                    <input
                        id="<?= aman($nama) ?>"
                        name="<?= aman($nama) ?>"
                        type="<?= aman($tipe) ?>"
                        value="<?= aman($data[$nama]) ?>"

                        <?php if ($tipe === 'text'): ?>
                            maxlength="<?= $batas ?>"
                        <?php endif; ?>

                        <?php if ($tipe === 'number'): ?>
                            min="<?= $batas ?>"
                            max="2147483647"
                        <?php endif; ?>

                        required
                    >
                </p>

            <?php endforeach; ?>

            <div class="aksi-form">

                <button type="submit">
                    Simpan transaksi
                </button>

                <a href="/">
                    Kembali ke daftar
                </a>

            </div>

        </form>

    </main>

</body>
</html>
