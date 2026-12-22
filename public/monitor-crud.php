
<?php
date_default_timezone_set('Asia/Jakarta');

function aman(mixed $nilai): string
{
    return htmlspecialchars((string) $nilai, ENT_QUOTES, 'UTF-8');
}

function angka(mixed $nilai, int $desimal = 0): string
{
    return number_format((float) $nilai, $desimal, ',', '.');
}

$daftarOperasi = ['SELECT', 'INSERT', 'UPDATE', 'DELETE'];

$statistik = [
    'SELECT' => 0,
    'INSERT' => 0,
    'UPDATE' => 0,
    'DELETE' => 0,
];

$durasiTerakhir = [
    'SELECT' => null,
    'INSERT' => null,
    'UPDATE' => null,
    'DELETE' => null,
];

$totalAktivitas = 0;
$totalBerhasil = 0;
$totalGagal = 0;
$rataDurasi = 0;
$persenBerhasil = 0;
$riwayat = [];
$pesan = '';

$operasi = $_GET['operasi'] ?? '';
$status = $_GET['status'] ?? '';
$auto = ($_GET['auto'] ?? '') === '1';

if (!in_array($operasi, $daftarOperasi, true)) {
    $operasi = '';
}

if (!in_array($status, ['Berhasil', 'Gagal'], true)) {
    $status = '';
}

try {
    require_once __DIR__ . '/../koneksi.php';

    // Menghitung jumlah setiap operasi
    $query = $pdo->query(
        'SELECT operasi, COUNT(*) AS jumlah
         FROM public.log_performa
         GROUP BY operasi'
    );

    foreach ($query->fetchAll() as $baris) {
        $statistik[$baris['operasi']] = (int) $baris['jumlah'];
    }

    // Mengambil ringkasan seluruh aktivitas
    $query = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            COUNT(*) FILTER (
                WHERE status = 'Berhasil'
            ) AS berhasil,
            COUNT(*) FILTER (
                WHERE status = 'Gagal'
            ) AS gagal,
            COALESCE(AVG(durasi_ms), 0) AS rata_durasi
         FROM public.log_performa"
    );

    $ringkasan = $query->fetch();

    $totalAktivitas = (int) $ringkasan['total'];
    $totalBerhasil = (int) $ringkasan['berhasil'];
    $totalGagal = (int) $ringkasan['gagal'];
    $rataDurasi = (float) $ringkasan['rata_durasi'];

    if ($totalAktivitas > 0) {
        $persenBerhasil =
            ($totalBerhasil / $totalAktivitas) * 100;
    }

    // Mengambil durasi terakhir yang berhasil
    $query = $pdo->query(
        "SELECT DISTINCT ON (operasi)
                operasi, durasi_ms
         FROM public.log_performa
         WHERE status = 'Berhasil'
         ORDER BY operasi, id_log DESC"
    );

    foreach ($query->fetchAll() as $baris) {
        $durasiTerakhir[$baris['operasi']] =
            (float) $baris['durasi_ms'];
    }

    // Filter riwayat aktivitas
    $kondisi = [];
    $parameter = [];

    if ($operasi !== '') {
        $kondisi[] = 'operasi = :operasi';
        $parameter['operasi'] = $operasi;
    }

    if ($status !== '') {
        $kondisi[] = 'status = :status';
        $parameter['status'] = $status;
    }

    $where = $kondisi
        ? ' WHERE ' . implode(' AND ', $kondisi)
        : '';

    // Mengambil 100 aktivitas terbaru
    $query = $pdo->prepare(
        'SELECT id_log, waktu, operasi,
                kode_penjualan, durasi_ms,
                status, keterangan
         FROM public.log_performa'
        . $where .
        ' ORDER BY id_log DESC
          LIMIT 100'
    );

    $query->execute($parameter);
    $riwayat = $query->fetchAll();

} catch (PDOException $e) {
    error_log($e->getMessage());

    $pesan = 'Data monitoring belum dapat dimuat.
              Silakan periksa koneksi database.';
}

$maksDurasi = max(
    1,
    ...array_map(
        fn($nilai) => (float) $nilai,
        array_values($durasiTerakhir)
    )
);

$informasiOperasi = [
    'SELECT' => ['Pencarian data', 'select'],
    'INSERT' => ['Penambahan data', 'insert'],
    'UPDATE' => ['Perubahan data', 'update'],
    'DELETE' => ['Penghapusan data', 'delete'],
];

$waktuRefresh = date('d/m/Y H:i:s');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <?php if ($auto): ?>
        <meta http-equiv="refresh" content="10">
    <?php endif; ?>

    <title>Live CRUD Monitor | Ruang Buku</title>

    <link rel="stylesheet" href="/style.css?v=3">

    <style>










        .monitor-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .monitor-heading h2 {
            font-family: Georgia, serif;
            font-size: 29px;
            margin: 0 0 7px;
        }

        .monitor-heading p {
            color: #52768b;
            margin: 0;
            font-size: 14px;
        }

        .indikator-live {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 15px;
            background: #dff8f2;
            color: #187c65;
            border-radius: 30px;
            font-size: 12px;
            font-weight: bold;
        }

        .indikator-live.off {
            background: #e3f3fc;
            color: #145b80;
        }

        .indikator-live.error {
            background: #fce8e8;
            color: #b94a48;
        }

        .titik-live {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: currentColor;
        }

        .grid-operasi {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 22px;
        }

        .kartu-operasi {
            background: white;
            padding: 23px;
            border-radius: 16px;
            border: 1px solid #dce9f2;
            box-shadow: 0 4px 15px rgba(18, 62, 89, .04);
            border-top: 4px solid var(--warna);
        }

        .select {
            --warna: #23749f;
            --lembut: #e3f3fc;
        }

        .insert {
            --warna: #299b82;
            --lembut: #dff8f2;
        }

        .update {
            --warna: #b88a32;
            --lembut: #fff0ce;
        }

        .delete {
            --warna: #c76c6c;
            --lembut: #fce8e8;
        }

        .label-operasi {
            display: inline-block;
            color: var(--warna);
            background: var(--lembut);
            font-weight: bold;
            font-size: 12px;
            padding: 7px 12px;
            border-radius: 7px;
        }

        .kartu-operasi h3 {
            font-size: 35px;
            margin: 16px 0 5px;
            font-family: Georgia, serif;
        }

        .kartu-operasi p {
            color: #52768b;
            font-size: 13px;
            margin: 0;
        }

        .grid-ringkasan {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 24px;
        }

        .ringkasan {
            padding: 18px;
            border-radius: 12px;
            background: #e3f3fc;
            border: 1px solid #d3e7f3;
        }

        .ringkasan small {
            display: block;
            color: #52768b;
            margin-bottom: 9px;
        }

        .ringkasan strong {
            font-size: 23px;
            color: #123e59;
        }

        .panel-monitor {
            background: white;
            border: 1px solid #dce9f2;
            border-radius: 17px;
            padding: 25px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(18, 62, 89, .04);
        }

        .panel-monitor h3 {
            font-family: Georgia, serif;
            font-size: 23px;
            margin: 0 0 8px;
            color: #123e59;
        }

        .panel-monitor .deskripsi {
            font-size: 13px;
            color: #52768b;
            line-height: 1.7;
            margin: 0 0 22px;
        }

        .grafik-baris {
            margin: 19px 0;
        }

        .grafik-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            font-size: 13px;
            margin-bottom: 9px;
        }

        .grafik-label strong {
            color: var(--warna);
        }

        .grafik-track {
            height: 13px;
            border-radius: 20px;
            background: #edf3f7;
            overflow: hidden;
        }

        .grafik-isi {
            height: 100%;
            border-radius: 20px;
            background: var(--warna);
        }

        .catatan-grafik {
            background: #f2f8fc;
            color: #52768b;
            padding: 13px 16px;
            border-radius: 9px;
            font-size: 12px;
            line-height: 1.7;
            margin-top: 20px;
        }

        .filter-monitor {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 14px;
            padding: 18px;
            background: #f2f8fc;
            border-radius: 12px;
            margin-bottom: 20px;
        }

        .filter-item {
            flex: 1;
            min-width: 145px;
        }

        .filter-item label {
            display: block;
            font-size: 12px;
            color: #52768b;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .filter-item select {
            width: 100%;
            background: white;
            color: #123e59;
            border: 1px solid #c9dce8;
            padding: 11px;
            border-radius: 8px;
            font-size: 13px;
        }

        .tombol-monitor {
            display: inline-block;
            background: #145b80;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 12px 18px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
        }

        .tombol-monitor:hover {
            background: #123e59;
        }

        .tombol-reset {
            background: white;
            color: #145b80;
            border: 1px solid #c9dce8;
        }

        .tombol-reset:hover {
            background: #e3f3fc;
        }

        .kontrol-refresh {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin: 0 0 18px;
        }

        .kontrol-refresh small {
            color: #52768b;
        }

        .aksi-refresh {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .tabel-monitor {
            width: 100%;
            overflow-x: auto;
        }

        .tabel-monitor table {
            width: 100%;
            min-width: 980px;
            border-collapse: collapse;
            font-size: 12px;
        }

        .tabel-monitor th {
            background: #e3f3fc;
            color: #123e59;
            padding: 15px 12px;
            text-align: left;
            white-space: nowrap;
        }

        .tabel-monitor td {
            padding: 15px 12px;
            border-bottom: 1px solid #e6eff5;
            vertical-align: top;
            line-height: 1.6;
        }

        .tabel-monitor tbody tr:hover {
            background: #f5faff;
        }

        .tabel-monitor .waktu {
            white-space: nowrap;
        }

        .tabel-monitor .durasi {
            font-weight: bold;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .tabel-monitor .keterangan {
            min-width: 230px;
            max-width: 400px;
            color: #52768b;
            overflow-wrap: anywhere;
        }

        .status-berhasil,
        .status-gagal {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        .status-berhasil {
            color: #187c65;
            background: #dff8f2;
        }

        .status-gagal {
            color: #b94a48;
            background: #fce8e8;
        }

        .kosong-monitor {
            padding: 35px;
            text-align: center;
            color: #52768b;
        }

        .pesan-error {
            background: #fce8e8;
            color: #b94a48;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }

        .monitor-footer {
            text-align: center;
            color: #52768b;
            font-size: 12px;
            line-height: 1.8;
            padding: 10px 15px 30px;
        }

        @media (max-width: 900px) {
            .grid-operasi,
            .grid-ringkasan {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 600px) {




            .monitor-heading h2 {
                font-size: 24px;
            }

            .grid-operasi,
            .grid-ringkasan {
                gap: 10px;
            }

            .kartu-operasi {
                padding: 15px;
            }

            .kartu-operasi h3 {
                font-size: 28px;
            }

            .ringkasan {
                padding: 14px;
            }

            .ringkasan strong {
                font-size: 19px;
            }

            .panel-monitor {
                padding: 17px;
            }

            .filter-item {
                min-width: 100%;
            }
        }
    
        /* Shared visual language from Uji Index and style.css */
        .monitor-heading { margin-bottom: 22px; gap: 14px; }
        .monitor-heading h2 { font: inherit; font-size: 1.4rem; font-weight: 700; margin: 0; }
        .monitor-heading p { margin: 7px 0 0; font-size: .9rem; font-weight: 400; }
        .label-kecil { font-size: .7rem; font-weight: 700; letter-spacing: 1.5px; color: #23749f; text-transform: uppercase; margin-bottom: 10px; }
        .grid-operasi { gap: 15px; }
        .kartu-operasi, .panel-monitor { background: white; border: 1px solid #d3e7f3; border-radius: 18px; padding: 22px; box-shadow: 0 5px 20px #145b8008; }
        .kartu-operasi h3 { font: 700 clamp(1.5rem, 3vw, 2.1rem) Georgia, serif; margin: 16px 0 8px; }
        .kartu-operasi p { font-size: .8rem; }
        .stat-atas { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .stat-label { font-size: .85rem; color: #52768b; font-weight: 600; }
        .stat-ikon { width: 36px; height: 36px; border-radius: 11px; background: var(--lembut); color: var(--warna); display: grid; place-items: center; font-size: 19px; }
        .panel-monitor h3 { font: 700 1.2rem system-ui, sans-serif; }
        .ringkasan { background: linear-gradient(125deg,#fff,#eaf7ff); border-radius: 12px; }
        .ringkasan strong { font-family: Georgia, serif; }
        .grafik-track { height: 19px; border-radius: 6px; background: #edf5fa; }
        .grafik-isi { border-radius: 6px; background: linear-gradient(90deg,#82c5e5,#23749f); }
        .filter-monitor { max-width: none; border: 1px solid #d3e7f3; background: #eff8ff; }
        .tombol-monitor { font: inherit; font-size: .85rem; font-weight: 650; border-radius: 9px; }
        .tabel-monitor { border: 1px solid #d3e7f3; border-radius: 12px; }
        .tabel-monitor table { font-size: .85rem; }
        .tabel-monitor th { background: #d9effc; }
        .tabel-monitor th, .tabel-monitor td { padding: 12px 14px; }
        .tabel-monitor td:last-child { white-space: normal; }
        .status-berhasil, .status-gagal { border-radius: 7px; font-size: .75rem; }
        .indikator-live { border-radius: 8px; }
        @media (max-width: 600px) {
            .kartu-operasi, .panel-monitor { padding: 15px; }
            .banner .tombol { margin-bottom: 6px; }
            .monitor-heading h2 { font-size: 1.4rem; }
        }
    </style>
</head>

<body>

    <!-- HEADER -->
    <header class="banner">
        <div>
            <h1>Ruang Buku</h1>

            <p>
                Monitoring aktivitas CRUD
                database penjualan buku.
            </p>

            <a class="tombol" href="/">
                ← Kembali ke daftar transaksi
            </a>
            <a class="tombol" href="/uji-index.php">Uji performa index</a>
        </div>

        <div class="rak-buku" aria-hidden="true">
            <span class="buku buku-novel">Novel</span>
            <span class="buku buku-komik">Komik</span>
            <span class="buku buku-sejarah">Sejarah</span>
        </div>
    </header>

    <main class="monitor-container">

        <!-- JUDUL DASHBOARD -->
        <div class="monitor-heading">

            <div>
                <div class="label-kecil">PostgreSQL Performance Lab</div>
                <h2>Monitoring aktivitas database</h2>

                <p>
                    Pantau aktivitas CRUD dan durasi query
                    penjualan buku secara langsung.
                </p>
            </div>

            <?php if ($pesan !== ''): ?>

                <div class="indikator-live error">
                    <span class="titik-live"></span>
                    Data tidak tersedia
                </div>

            <?php else: ?>

                <div class="indikator-live <?= $auto ? '' : 'off' ?>">
                    <span class="titik-live"></span>

                    <?= $auto
                        ? 'AUTO REFRESH AKTIF'
                        : 'MONITORING AKTIVITAS' ?>
                </div>

            <?php endif; ?>

        </div>

        <?php if ($pesan !== ''): ?>

            <div class="pesan-error" role="alert">
                <?= aman($pesan) ?>
            </div>

        <?php else: ?>

        <!-- KARTU OPERASI -->
        <section class="grid-operasi">

            <?php foreach ($informasiOperasi as $nama => $info): ?>

                <article class="kartu-operasi <?= aman($info[1]) ?>">

                    <div class="stat-atas">
                        <span class="stat-label"><?= aman($nama) ?></span>
                        <span class="stat-ikon" aria-hidden="true"><?= aman(['SELECT' => '⌕', 'INSERT' => '+', 'UPDATE' => '↻', 'DELETE' => '−'][$nama]) ?></span>
                    </div>

                    <h3>
                        <?= angka($statistik[$nama]) ?>
                    </h3>

                    <p>
                        <?= aman($info[0]) ?>
                    </p>

                </article>

            <?php endforeach; ?>

        </section>

        <!-- RINGKASAN -->
        <section class="grid-ringkasan">

            <div class="ringkasan">
                <small>Total aktivitas</small>
                <strong>
                    <?= angka($totalAktivitas) ?>
                </strong>
            </div>

            <div class="ringkasan">
                <small>Aktivitas berhasil</small>
                <strong>
                    <?= angka($totalBerhasil) ?>
                </strong>
            </div>

            <div class="ringkasan">
                <small>Rata-rata durasi</small>
                <strong>
                    <?= angka($rataDurasi, 3) ?> ms
                </strong>
            </div>

            <div class="ringkasan">
                <small>Tingkat keberhasilan</small>
                <strong>
                    <?= $totalAktivitas > 0
                        ? angka($persenBerhasil, 1) . '%'
                        : '—' ?>
                </strong>
            </div>

        </section>

        <!-- GRAFIK DURASI -->
        <section class="panel-monitor">

            <h3>Performa operasi terakhir</h3>

            <p class="deskripsi">
                Durasi aktivitas berhasil terakhir
                untuk setiap jenis operasi CRUD.
                Satuan pengukuran dalam milidetik.
            </p>

            <?php foreach ($informasiOperasi as $nama => $info): ?>

                <?php
                $nilai = $durasiTerakhir[$nama];

                $lebar = $nilai !== null
                    ? ($nilai / $maksDurasi) * 100
                    : 0;
                ?>

                <div class="grafik-baris <?= aman($info[1]) ?>">

                    <div class="grafik-label">

                        <strong>
                            <?= aman($nama) ?>
                        </strong>

                        <span>
                            <?= $nilai !== null
                                ? angka($nilai, 3) . ' ms'
                                : 'Belum ada aktivitas' ?>
                        </span>

                    </div>

                    <div class="grafik-track">

                        <div
                            class="grafik-isi"
                            style="width: <?= aman($lebar) ?>%"
                        ></div>

                    </div>

                </div>

            <?php endforeach; ?>

            <div class="catatan-grafik">
                Grafik menampilkan durasi aktivitas aktual
                yang diukur dari PHP melalui PDO.
                Hasil ini bukan perbandingan Index ON/OFF.
                Gunakan halaman Uji Performa Index untuk
                pengujian pengaruh indexing.
            </div>

        </section>

        <!-- RIWAYAT MONITORING -->
        <section class="panel-monitor">

            <h3>Riwayat aktivitas CRUD</h3>

            <p class="deskripsi">
                Riwayat pencarian, penambahan, perubahan,
                dan penghapusan transaksi yang tercatat
                dalam database PostgreSQL.
            </p>

            <!-- FILTER -->
            <form method="get" class="filter-monitor">

                <?php if ($auto): ?>
                    <input type="hidden" name="auto" value="1">
                <?php endif; ?>

                <div class="filter-item">

                    <label for="operasi">
                        Jenis operasi
                    </label>

                    <select id="operasi" name="operasi">

                        <option value="">
                            Semua operasi
                        </option>

                        <?php foreach ($daftarOperasi as $nama): ?>

                            <option
                                value="<?= aman($nama) ?>"
                                <?= $operasi === $nama
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= aman($nama) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="filter-item">

                    <label for="status">
                        Status aktivitas
                    </label>

                    <select id="status" name="status">

                        <option value="">
                            Semua status
                        </option>

                        <option
                            value="Berhasil"
                            <?= $status === 'Berhasil'
                                ? 'selected'
                                : '' ?>
                        >
                            Berhasil
                        </option>

                        <option
                            value="Gagal"
                            <?= $status === 'Gagal'
                                ? 'selected'
                                : '' ?>
                        >
                            Gagal
                        </option>

                    </select>

                </div>

                <button
                    class="tombol-monitor"
                    type="submit"
                >
                    Terapkan filter
                </button>

                <a
                    class="tombol-monitor tombol-reset"
                    href="/monitor-crud.php"
                >
                    Reset
                </a>

            </form>

            <!-- REFRESH -->
            <div class="kontrol-refresh">

                <small>
                    Terakhir diperbarui:
                    <?= aman($waktuRefresh) ?> WIB
                </small>

                <div class="aksi-refresh">

                    <a
                        class="tombol-monitor tombol-reset"
                        href="?<?= aman(http_build_query([
                            'operasi' => $operasi,
                            'status' => $status,
                            'auto' => $auto ? '1' : '0',
                        ])) ?>"
                    >
                        ↻ Refresh
                    </a>

                    <a
                        class="tombol-monitor"
                        href="?<?= aman(http_build_query([
                            'operasi' => $operasi,
                            'status' => $status,
                            'auto' => $auto ? '0' : '1',
                        ])) ?>"
                    >
                        <?= $auto
                            ? 'Matikan auto refresh'
                            : 'Auto refresh 10 detik' ?>
                    </a>

                </div>

            </div>

            <!-- TABEL -->
            <div class="tabel-monitor">

                <table>

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Waktu (WIB)</th>
                            <th>Operasi</th>
                            <th>Kode transaksi</th>
                            <th>Durasi</th>
                            <th>Status</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (!$riwayat): ?>

                            <tr>
                                <td colspan="7" class="kosong-monitor">
                                    Belum ada aktivitas yang sesuai.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($riwayat as $baris): ?>

                                <?php
                                $waktu = new DateTimeImmutable(
                                    $baris['waktu']
                                );

                                $waktu = $waktu->setTimezone(
                                    new DateTimeZone('Asia/Jakarta')
                                );
                                ?>

                                <tr>

                                    <td>
                                        #<?= aman($baris['id_log']) ?>
                                    </td>

                                    <td class="waktu">
                                        <?= aman($waktu->format('d/m/Y')) ?>
                                        <br>
                                        <?= aman($waktu->format('H:i:s')) ?>
                                    </td>

                                    <td>
                                        <span class="label-operasi <?= aman(
                                            strtolower($baris['operasi'])
                                        ) ?>">
                                            <?= aman($baris['operasi']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= aman(
                                            $baris['kode_penjualan'] ?? '—'
                                        ) ?>
                                    </td>

                                    <td class="durasi">
                                        <?= angka(
                                            $baris['durasi_ms'],
                                            3
                                        ) ?> ms
                                    </td>

                                    <td>
                                        <span class="<?= $baris['status']
                                            === 'Berhasil'
                                            ? 'status-berhasil'
                                            : 'status-gagal' ?>">
                                            <?= aman($baris['status']) ?>
                                        </span>
                                    </td>

                                    <td class="keterangan">
                                        <?= aman(
                                            $baris['keterangan'] ?? '—'
                                        ) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <p class="deskripsi" style="margin: 18px 0 0;">
                Menampilkan <?= angka(count($riwayat)) ?>
                aktivitas terbaru sesuai filter,
                maksimal 100 aktivitas.
            </p>

        </section>

        <!-- INFORMASI SISTEM -->
        <section class="panel-monitor">

            <h3>Tentang monitoring</h3>

            <p class="deskripsi">
                Sistem mencatat aktivitas CRUD yang
                dijalankan melalui website Ruang Buku.
                Setiap aktivitas menyimpan jenis operasi,
                durasi, waktu, status, dan keterangan
                ke dalam tabel log_performa.
            </p>

            <div class="grid-ringkasan" style="margin-bottom: 0;">

                <div class="ringkasan">
                    <small>Database</small>
                    <strong style="font-size: 16px;">
                        PostgreSQL
                    </strong>
                </div>

                <div class="ringkasan">
                    <small>Penyimpanan log</small>
                    <strong style="font-size: 16px;">
                        log_performa
                    </strong>
                </div>

                <div class="ringkasan">
                    <small>Aktivitas gagal</small>
                    <strong>
                        <?= angka($totalGagal) ?>
                    </strong>
                </div>

                <div class="ringkasan">
                    <small>Zona waktu</small>
                    <strong style="font-size: 16px;">
                        WIB (UTC+7)
                    </strong>
                </div>

            </div>

        </section>

        <?php endif; ?>

    </main>

    <footer class="monitor-footer">
        <strong>Ruang Buku</strong><br>
        Database Performance & CRUD Monitoring<br>
        PHP Native · PostgreSQL · PDO
    </footer>

</body>
</html>
