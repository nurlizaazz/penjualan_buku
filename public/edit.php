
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

$kolom = [
    'kode_buku'         => ['Kode buku', 'text', 20],
    'judul_buku'        => ['Judul buku', 'text', 100],
    'genre_buku'        => ['Genre', 'text', 50],
    'jumlah_terjual'    => ['Jumlah terjual', 'number', 1],
    'harga_satuan'      => ['Harga satuan', 'number', 0],
    'tanggal_penjualan' => ['Tanggal penjualan', 'date', null],
];

$data = [];
$pesan = '';

try {
    require_once __DIR__ . '/../koneksi.php';

    $query = $pdo->prepare(
        'SELECT kode_buku, judul_buku, genre_buku, jumlah_terjual,
                harga_satuan, tanggal_penjualan
         FROM public.penjualan_buku WHERE kode_penjualan = :kode'
    );
    $query->execute(['kode' => $kode]);
    $data = $query->fetch(PDO::FETCH_ASSOC);

    if (!$data) {
        http_response_code(404);
        throw new InvalidArgumentException('Transaksi tidak ditemukan.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
            throw new InvalidArgumentException('Formulir kedaluwarsa. Silakan coba lagi.');
        }

        foreach ($kolom as $nama => [$label, $tipe, $batas]) {
            $nilai = $_POST[$nama] ?? '';
            $data[$nama] = is_string($nilai) ? trim($nilai) : '';
        }

        foreach ($kolom as $nama => [$label, $tipe, $batas]) {
            $nilai = $data[$nama];

            if ($nilai === '') {
                throw new InvalidArgumentException("$label wajib diisi.");
            }
            if ($tipe === 'text' && mb_strlen($nilai) > $batas) {
                throw new InvalidArgumentException("$label maksimal $batas karakter.");
            }
            if ($tipe === 'number' && filter_var(
                $nilai,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => $batas, 'max_range' => 2147483647]]
            ) === false) {
                throw new InvalidArgumentException("$label harus berupa bilangan bulat yang valid.");
            }
        }

        $tanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $data['tanggal_penjualan']);
        if (!$tanggal || $tanggal->format('Y-m-d') !== $data['tanggal_penjualan']) {
            throw new InvalidArgumentException('Tanggal penjualan tidak valid.');
        }

        $query = $pdo->prepare(
            'UPDATE public.penjualan_buku
             SET kode_buku = :kode_buku, judul_buku = :judul_buku,
                 genre_buku = :genre_buku, jumlah_terjual = :jumlah_terjual,
                 harga_satuan = :harga_satuan, tanggal_penjualan = :tanggal_penjualan,
                 total_harga = :total_harga
             WHERE kode_penjualan = :kode'
        );
        $query->execute($data + [
            'total_harga' => (int) $data['jumlah_terjual'] * (int) $data['harga_satuan'],
            'kode' => $kode,
        ]);

        if ($query->rowCount() === 0) {
            throw new InvalidArgumentException('Transaksi sudah tidak tersedia.');
        }

        header('Location: /', true, 303);
        exit;
    }
} catch (InvalidArgumentException $e) {
    $pesan = $e->getMessage();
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
    <title>Edit transaksi | Ruang Buku</title>
    <link rel="stylesheet" href="/style.css?v=3">
</head>
<body class="halaman-form">
    <main class="kartu-form">
        <h1>Edit transaksi</h1>
        <p>Kode transaksi: <strong><?= aman($kode) ?></strong></p>

        <?php if ($pesan !== ''): ?>
            <p role="alert"><?= aman($pesan) ?></p>
        <?php endif; ?>

        <?php if ($data): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= aman($_SESSION['csrf']) ?>">

                <?php foreach ($kolom as $nama => [$label, $tipe, $batas]): ?>
                    <p>
                        <label for="<?= aman($nama) ?>"><?= aman($label) ?></label><br>
                        <input
                            id="<?= aman($nama) ?>"
                            name="<?= aman($nama) ?>"
                            type="<?= aman($tipe) ?>"
                            value="<?= aman($data[$nama]) ?>"
                            <?php if ($tipe === 'text'): ?>maxlength="<?= $batas ?>"<?php endif; ?>
                            <?php if ($tipe === 'number'): ?>min="<?= $batas ?>" max="2147483647"<?php endif; ?>
                            required
                        >
                    </p>
                <?php endforeach; ?>

                <div class="aksi-form">
                    <button type="submit">Simpan perubahan</button>
                    <a href="/">Kembali ke daftar</a>
                </div>
            </form>
        <?php else: ?>
            <p><a href="/">Kembali ke daftar</a></p>
        <?php endif; ?>
    </main>
</body>
</html>
