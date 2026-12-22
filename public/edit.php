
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

$kolom = [
    'kode_buku'         => ['Kode buku', 'text', 20],
    'judul_buku'        => ['Judul buku', 'text', 100],
    'genre_buku'        => ['Genre', 'text', 50],
    'jumlah_terjual'    => ['Jumlah terjual', 'number', 1],
    'harga_satuan'      => ['Harga satuan', 'number', 0],
    'tanggal_penjualan' => ['Tanggal penjualan', 'date', null],
];

$data = [];
$dataLama = [];
$pesan = '';

// Persiapan monitoring UPDATE
$mulai = null;
$durasi = 0;

try {
    require_once __DIR__ . '/../koneksi.php';
    require_once __DIR__ . '/../monitor.php';

    // Mengambil data transaksi yang akan diedit
    $query = $pdo->prepare(
        'SELECT kode_buku, judul_buku, genre_buku, jumlah_terjual,
                harga_satuan, tanggal_penjualan
         FROM public.penjualan_buku
         WHERE kode_penjualan = :kode'
    );

    $query->execute(['kode' => $kode]);
    $data = $query->fetch(PDO::FETCH_ASSOC);

    if (!$data) {
        http_response_code(404);
        throw new InvalidArgumentException(
            'Transaksi tidak ditemukan.'
        );
    }

    // Menyimpan data sebelum perubahan
    $dataLama = $data;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // Validasi CSRF
        $token = $_POST['csrf'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf'], $token)
        ) {
            throw new InvalidArgumentException(
                'Formulir kedaluwarsa. Silakan coba lagi.'
            );
        }

        // Mengambil data dari formulir
        foreach ($kolom as $nama => [$label, $tipe, $batas]) {
            $nilai = $_POST[$nama] ?? '';
            $data[$nama] = is_string($nilai) ? trim($nilai) : '';
        }

        // Validasi input
        foreach ($kolom as $nama => [$label, $tipe, $batas]) {

            $nilai = $data[$nama];

            if ($nilai === '') {
                throw new InvalidArgumentException(
                    "$label wajib diisi."
                );
            }

            if (
                $tipe === 'text' &&
                mb_strlen($nilai) > $batas
            ) {
                throw new InvalidArgumentException(
                    "$label maksimal $batas karakter."
                );
            }

            if (
                $tipe === 'number' &&
                filter_var(
                    $nilai,
                    FILTER_VALIDATE_INT,
                    [
                        'options' => [
                            'min_range' => $batas,
                            'max_range' => 2147483647
                        ]
                    ]
                ) === false
            ) {
                throw new InvalidArgumentException(
                    "$label harus berupa bilangan bulat yang valid."
                );
            }
        }

        // Validasi tanggal
        $tanggal = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $data['tanggal_penjualan']
        );

        if (
            !$tanggal ||
            $tanggal->format('Y-m-d') !== $data['tanggal_penjualan']
        ) {
            throw new InvalidArgumentException(
                'Tanggal penjualan tidak valid.'
            );
        }

        // Menghitung total harga baru
        $totalHarga =
            (int) $data['jumlah_terjual'] *
            (int) $data['harga_satuan'];

        // Mulai pengukuran waktu UPDATE
        $mulai = hrtime(true);

        $query = $pdo->prepare(
            'UPDATE public.penjualan_buku
             SET kode_buku = :kode_buku,
                 judul_buku = :judul_buku,
                 genre_buku = :genre_buku,
                 jumlah_terjual = :jumlah_terjual,
                 harga_satuan = :harga_satuan,
                 tanggal_penjualan = :tanggal_penjualan,
                 total_harga = :total_harga
             WHERE kode_penjualan = :kode'
        );

        $query->execute($data + [
            'total_harga' => $totalHarga,
            'kode' => $kode,
        ]);

        // Menghitung durasi UPDATE dalam milidetik
        $durasi = (hrtime(true) - $mulai) / 1000000;
        $mulai = null;

        // Memeriksa apakah transaksi berhasil diperbarui
        if ($query->rowCount() === 0) {

            catatPerforma(
                $pdo,
                'UPDATE',
                $kode,
                $durasi,
                'Gagal',
                'UPDATE gagal: transaksi sudah tidak tersedia'
            );

            throw new InvalidArgumentException(
                'Transaksi sudah tidak tersedia.'
            );
        }

        // Membandingkan data lama dan data baru
        $perubahan = [];

        foreach ($kolom as $nama => [$label, $tipe, $batas]) {

            $nilaiLama = (string) ($dataLama[$nama] ?? '');
            $nilaiBaru = (string) $data[$nama];

            if ($tipe === 'number') {
                $nilaiLama = (string) (int) $nilaiLama;
                $nilaiBaru = (string) (int) $nilaiBaru;
            }

            if ($nilaiLama !== $nilaiBaru) {
                $perubahan[] =
                    $label . ': ' .
                    $nilaiLama . ' → ' .
                    $nilaiBaru;
            }
        }

        // Membuat keterangan aktivitas
        $keterangan = 'Memperbarui transaksi';

        if ($perubahan) {
            $keterangan .= ' | ' . implode(' | ', $perubahan);
        } else {
            $keterangan .= ' | Tidak ada perubahan nilai pada formulir';
        }

        $keterangan .= ' | Total harga: Rp'
            . number_format($totalHarga, 0, ',', '.');

        // Simpan aktivitas UPDATE berhasil
        catatPerforma(
            $pdo,
            'UPDATE',
            $kode,
            $durasi,
            'Berhasil',
            $keterangan
        );

        header('Location: /', true, 303);
        exit;
    }

} catch (InvalidArgumentException $e) {

    $pesan = $e->getMessage();

} catch (PDOException $e) {

    // Catat kegagalan jika query UPDATE sudah dicoba
    if ($mulai !== null) {

        $durasi = (hrtime(true) - $mulai) / 1000000;

        if (
            isset($pdo) &&
            $pdo instanceof PDO &&
            function_exists('catatPerforma')
        ) {
            catatPerforma(
                $pdo,
                'UPDATE',
                $kode,
                $durasi,
                'Gagal',
                'UPDATE gagal: kesalahan database'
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
    <title>Edit transaksi | Ruang Buku</title>
    <link rel="stylesheet" href="/style.css?v=3">
</head>

<body class="halaman-form">

    <main class="kartu-form">

        <h1>Edit transaksi</h1>

        <p>
            Kode transaksi:
            <strong><?= aman($kode) ?></strong>
        </p>

        <?php if ($pesan !== ''): ?>

            <p role="alert">
                <?= aman($pesan) ?>
            </p>

        <?php endif; ?>

        <?php if ($data): ?>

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
                        Simpan perubahan
                    </button>

                    <a href="/">
                        Kembali ke daftar
                    </a>

                </div>

            </form>

        <?php else: ?>

            <p>
                <a href="/">Kembali ke daftar</a>
            </p>

        <?php endif; ?>

    </main>

</body>
</html>
