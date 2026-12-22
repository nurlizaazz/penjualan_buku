
<?php
function tampil(mixed $nilai): string
{
    return htmlspecialchars((string) $nilai, ENT_QUOTES, 'UTF-8');
}

$filter = [];
foreach (['genre', 'jumlah', 'tanggal_mulai'] as $nama) {
    $nilai = $_GET[$nama] ?? '';
    $filter[$nama] = is_string($nilai) ? trim($nilai) : '';
}

$kondisi = [];
$parameter = [];
$pesan = '';
$jumlahTransaksi = null;
$transaksi = [];
$perHalaman = 25;
$totalHalaman = 1;

$halaman = filter_input(INPUT_GET, 'halaman', FILTER_VALIDATE_INT, [
    'options' => ['default' => 1, 'min_range' => 1],
]);

if ($filter['genre'] !== '') {
    $kondisi[] = 'genre_buku = :genre';
    $parameter['genre'] = $filter['genre'];
}

if ($filter['jumlah'] !== '') {
    $jumlah = filter_var($filter['jumlah'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 2147483647],
    ]);

    if ($jumlah === false) {
        $pesan = 'Jumlah terjual harus berupa bilangan bulat positif.';
    } else {
        $kondisi[] = 'jumlah_terjual = :jumlah';
        $parameter['jumlah'] = $jumlah;
    }
}

if ($filter['tanggal_mulai'] !== '' && $pesan === '') {
    $tanggal = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $filter['tanggal_mulai']
    );

    if (!$tanggal || $tanggal->format('Y-m-d') !== $filter['tanggal_mulai']) {
        $pesan = 'Isi tanggal mulai yang valid.';
    } else {
        $kondisi[] = 'tanggal_penjualan >= :tanggal_mulai';
        $parameter['tanggal_mulai'] = $filter['tanggal_mulai'];
    }
}

$where = $kondisi ? ' WHERE ' . implode(' AND ', $kondisi) : '';

// Persiapan monitoring SELECT
$mulai = null;
$durasi = 0;

if ($pesan === '') {
    try {
        require_once __DIR__ . '/../koneksi.php';
        require_once __DIR__ . '/../monitor.php';

        // Mulai pengukuran waktu SELECT COUNT
        $mulai = hrtime(true);

        $hitung = $pdo->prepare(
            'SELECT COUNT(*) FROM public.penjualan_buku' . $where
        );

        $hitung->execute($parameter);
        $jumlahTransaksi = (int) $hitung->fetchColumn();

        $durasi += (hrtime(true) - $mulai) / 1000000;
        $mulai = null;

        // Menghitung pagination
        $totalHalaman = max(
            1,
            (int) ceil($jumlahTransaksi / $perHalaman)
        );

        $halaman = min($halaman, $totalHalaman);
        $offset = ($halaman - 1) * $perHalaman;

        // Mulai pengukuran waktu SELECT data
        $mulai = hrtime(true);

        $query = $pdo->prepare(
            'SELECT kode_penjualan, kode_buku, judul_buku, genre_buku,
                    jumlah_terjual, harga_satuan, tanggal_penjualan, total_harga
             FROM public.penjualan_buku' . $where .
            ' ORDER BY kode_penjualan DESC LIMIT :batas OFFSET :offset'
        );

        foreach ($parameter as $nama => $nilai) {
            $query->bindValue(
                ':' . $nama,
                $nilai,
                is_int($nilai) ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }

        $query->bindValue(':batas', $perHalaman, PDO::PARAM_INT);
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);

        $query->execute();

        $transaksi = $query->fetchAll(PDO::FETCH_ASSOC);

        // Menghitung total durasi SELECT dalam milidetik
        $durasi += (hrtime(true) - $mulai) / 1000000;
        $mulai = null;

        // Membuat keterangan aktivitas
        $detailFilter = [];

        if ($filter['genre'] !== '') {
            $detailFilter[] = 'Genre: ' . $filter['genre'];
        }

        if ($filter['jumlah'] !== '') {
            $detailFilter[] = 'Jumlah: ' . $filter['jumlah'];
        }

        if ($filter['tanggal_mulai'] !== '') {
            $detailFilter[] = 'Tanggal mulai: ' . $filter['tanggal_mulai'];
        }

        if ($detailFilter) {
            $keterangan = 'Pencarian transaksi | '
                . implode(' | ', $detailFilter);
        } else {
            $keterangan = 'Menampilkan daftar transaksi';
        }

        $keterangan .= ' | Halaman: ' . $halaman;
        $keterangan .= ' | Total hasil: ' . $jumlahTransaksi;
        $keterangan .= ' | Baris ditampilkan: ' . count($transaksi);

        // Simpan aktivitas SELECT berhasil
        catatPerforma(
            $pdo,
            'SELECT',
            null,
            $durasi,
            'Berhasil',
            $keterangan
        );

    } catch (PDOException $e) {

        // Menghitung durasi apabila query gagal
        if ($mulai !== null) {
            $durasi += (hrtime(true) - $mulai) / 1000000;
        }

        // Simpan aktivitas SELECT gagal jika koneksi tersedia
        if (
            isset($pdo) &&
            $pdo instanceof PDO &&
            function_exists('catatPerforma')
        ) {
            catatPerforma(
                $pdo,
                'SELECT',
                null,
                $durasi,
                'Gagal',
                'Gagal memuat atau mencari transaksi'
            );
        }

        $jumlahTransaksi = null;
        $pesan = 'Data belum bisa dimuat. Cek pesan di Terminal VS Code.';

        error_log($e->getMessage());
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ruang Buku</title>
    <link rel="stylesheet" href="/style.css?v=3">

    <style>
        .kepala-daftar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
        }

        .kepala-daftar p {
            margin: 5px 0 0;
        }

        .filter-transaksi {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            align-items: end;
            gap: 12px;
            max-width: none;
            margin-bottom: 16px;
            padding: 16px;
        }

        .filter-transaksi label {
            display: grid;
        }

        .aksi-filter {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }
    </style>
</head>
<body>
    <header class="banner">
        <div>
            <h1>Ruang Buku</h1>
            <p>Kelola transaksi penjualan buku dari satu tempat.</p>
        </div>

        <div class="rak-buku" aria-hidden="true">
            <span class="buku buku-novel">Novel</span>
            <span class="buku buku-komik">Komik</span>
            <span class="buku buku-sejarah">Sejarah</span>
        </div>
    </header>

    <main>
        <div class="kepala-daftar">
            <div>
                <h2>Daftar transaksi</h2>

                <?php if ($jumlahTransaksi !== null): ?>
                    <p>
                        <?= number_format($jumlahTransaksi, 0, ',', '.') ?>
                        transaksi
                    </p>
                <?php endif; ?>
            </div>

            <div class="tombol-daftar">
                <a class="tombol" href="/tambah.php">
                    + Tambah transaksi
                </a>

                <a class="tombol tombol-sekunder" href="/uji-index.php">
                    Uji index
                </a>

                <a class="tombol tombol-sekunder" href="/monitor-crud.php">
                    Live CRUD Monitor
                </a>
            </div>
        </div>

        <form method="get" action="/" class="filter-transaksi">
            <label>
                Genre
                <input
                    name="genre"
                    placeholder="Contoh: Novel"
                    value="<?= tampil($filter['genre']) ?>"
                >
            </label>

            <label>
                Jumlah terjual
                <input
                    type="number"
                    name="jumlah"
                    min="1"
                    max="2147483647"
                    value="<?= tampil($filter['jumlah']) ?>"
                >
            </label>

            <label>
                Tanggal mulai
                <input
                    type="date"
                    name="tanggal_mulai"
                    value="<?= tampil($filter['tanggal_mulai']) ?>"
                >
            </label>

            <div class="aksi-filter">
                <button type="submit">Cari</button>
                <a href="/">Reset</a>
            </div>
        </form>

        <?php if ($pesan !== ''): ?>
            <p role="alert"><?= tampil($pesan) ?></p>
        <?php endif; ?>

        <?php if ($jumlahTransaksi !== null): ?>

            <div class="tabel-transaksi">
                <table>
                    <thead>
                        <tr>
                            <th>Kode transaksi</th>
                            <th>Kode buku</th>
                            <th>Judul buku</th>
                            <th>Genre</th>
                            <th>Jumlah terjual</th>
                            <th>Harga satuan</th>
                            <th>Tanggal</th>
                            <th>Total harga</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($transaksi as $baris): ?>

                            <?php
                            $kode = rawurlencode(
                                $baris['kode_penjualan']
                            );
                            ?>

                            <tr>
                                <td>
                                    <?= tampil($baris['kode_penjualan']) ?>
                                </td>

                                <td>
                                    <?= tampil($baris['kode_buku']) ?>
                                </td>

                                <td>
                                    <?= tampil($baris['judul_buku']) ?>
                                </td>

                                <td>
                                    <?= tampil($baris['genre_buku']) ?>
                                </td>

                                <td>
                                    <?= tampil($baris['jumlah_terjual']) ?>
                                </td>

                                <td>
                                    Rp<?= number_format(
                                        (int) $baris['harga_satuan'],
                                        0,
                                        ',',
                                        '.'
                                    ) ?>
                                </td>

                                <td>
                                    <?= tampil($baris['tanggal_penjualan']) ?>
                                </td>

                                <td>
                                    Rp<?= number_format(
                                        (int) $baris['total_harga'],
                                        0,
                                        ',',
                                        '.'
                                    ) ?>
                                </td>

                                <td>
                                    <a href="/edit.php?kode=<?= $kode ?>">
                                        Edit
                                    </a>

                                    |

                                    <a href="/hapus.php?kode=<?= $kode ?>">
                                        Hapus
                                    </a>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$transaksi): ?>
                            <tr>
                                <td colspan="9">
                                    Tidak ada transaksi yang cocok.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalHalaman > 1): ?>

                <nav aria-label="Halaman transaksi">

                    <?php if ($halaman > 1): ?>

                        <a href="/?<?= tampil(http_build_query(
                            $filter + ['halaman' => $halaman - 1]
                        )) ?>">
                            Sebelumnya
                        </a>

                    <?php endif; ?>

                    <span>
                        Halaman <?= $halaman ?>
                        dari <?= $totalHalaman ?>
                    </span>

                    <?php if ($halaman < $totalHalaman): ?>

                        <a href="/?<?= tampil(http_build_query(
                            $filter + ['halaman' => $halaman + 1]
                        )) ?>">
                            Berikutnya
                        </a>

                    <?php endif; ?>

                </nav>

            <?php endif; ?>

        <?php endif; ?>
    </main>
</body>
</html>
