
<?php
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$hasil = [];
$pesan = '';
$jumlahData = null;
$waktuUji = '';

function tampil(mixed $nilai): string
{
    return htmlspecialchars(
        (string) $nilai,
        ENT_QUOTES,
        'UTF-8'
    );
}

function angka(float $nilai, int $desimal = 3): string
{
    return number_format($nilai, $desimal, ',', '.');
}

function ukurQuery(PDO $pdo, string $sql): array
{
    $stmt = $pdo->query(
        'EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) ' . $sql
    );

    $json = json_decode(
        $stmt->fetchColumn(),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    $data = $json[0];

    return [
        'sql' => trim($sql),
        'planning' => $data['Planning Time'],
        'execution' => $data['Execution Time'],
        'plan' => $data['Plan'],
        'detail' => json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        ),
    ];
}

function metodeScan(array $plan): array
{
    $metode = [];

    if (isset($plan['Node Type'])) {
        $nama = $plan['Node Type'];

        if (isset($plan['Index Name'])) {
            $nama .= ' (' . $plan['Index Name'] . ')';
        }

        $metode[] = $nama;
    }

    foreach ($plan['Plans'] ?? [] as $anak) {
        $metode = array_merge(
            $metode,
            metodeScan($anak)
        );
    }

    return array_unique($metode);
}

require_once __DIR__ . '/../koneksi.php';

try {
    $jumlahData = (int) $pdo->query(
        'SELECT COUNT(*) FROM public.penjualan_buku'
    )->fetchColumn();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $token = $_POST['csrf'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf'], $token)
        ) {
            throw new RuntimeException(
                'Token formulir tidak valid.'
            );
        }

        $pdo->beginTransaction();

        $pdo->exec(
            "SET LOCAL statement_timeout = '30s'"
        );

        // Salinan sementara dari tabel asli.
        $pdo->exec(
            'CREATE TEMP TABLE benchmark_penjualan
             ON COMMIT DROP AS
             SELECT * FROM public.penjualan_buku'
        );

        // Primary key tetap aktif pada kedua mode.
        $pdo->exec(
            'ALTER TABLE benchmark_penjualan
             ADD PRIMARY KEY (kode_penjualan)'
        );

        $jumlahData = (int) $pdo->query(
            'SELECT COUNT(*) FROM benchmark_penjualan'
        )->fetchColumn();

        $kode = 'UJI-' . bin2hex(random_bytes(6));
        $kodeSQL = $pdo->quote($kode);

        $daftarQuery = [

            'SELECT' => "
                SELECT *
                FROM benchmark_penjualan
                WHERE genre_buku = 'Novel'
                AND jumlah_terjual = 5
                AND tanggal_penjualan >= '2026-01-01'
            ",

            'INSERT' => "
                INSERT INTO benchmark_penjualan (
                    kode_penjualan,
                    kode_buku,
                    judul_buku,
                    genre_buku,
                    jumlah_terjual,
                    harga_satuan,
                    tanggal_penjualan,
                    total_harga
                ) VALUES (
                    $kodeSQL,
                    'BK-UJI',
                    'Buku Pengujian Index',
                    'Novel',
                    5,
                    50000,
                    CURRENT_DATE,
                    250000
                )
            ",

            'UPDATE' => "
                UPDATE benchmark_penjualan
                SET jumlah_terjual = 10,
                    total_harga = 500000
                WHERE kode_penjualan = $kodeSQL
            ",

            'DELETE' => "
                DELETE FROM benchmark_penjualan
                WHERE kode_penjualan = $kodeSQL
            ",
        ];

        foreach (['OFF', 'ON'] as $mode) {

            if ($mode === 'ON') {
                $pdo->exec(
                    'CREATE INDEX idx_benchmark_pencarian
                     ON benchmark_penjualan (
                         genre_buku,
                         jumlah_terjual,
                         tanggal_penjualan
                     )'
                );
            }

            $pdo->exec('ANALYZE benchmark_penjualan');

            $pdo->exec('SAVEPOINT awal_pengujian');

            foreach ($daftarQuery as $operasi => $sql) {
                $hasil[$operasi][$mode] = ukurQuery(
                    $pdo,
                    $sql
                );
            }

            $pdo->exec(
                'ROLLBACK TO SAVEPOINT awal_pengujian'
            );

            $pdo->exec(
                'RELEASE SAVEPOINT awal_pengujian'
            );
        }

        $pdo->commit();

        $waktuUji = (new DateTimeImmutable(
            'now',
            new DateTimeZone('Asia/Jakarta')
        ))->format('d/m/Y H:i:s') . ' WIB';
    }

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $hasil = [];
    $pesan = 'Pengujian gagal. Silakan periksa log PHP.';
    error_log($e->getMessage());
}

$efisiensi = null;
$rasio = null;

if ($hasil) {
    $off = $hasil['SELECT']['OFF']['execution'];
    $on = $hasil['SELECT']['ON']['execution'];

    if ($off > 0) {
        $efisiensi = (($off - $on) / $off) * 100;
    }

    if ($on > 0) {
        $rasio = $off / $on;
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Uji Index | Ruang Buku</title>

    <link rel="stylesheet" href="/style.css?v=3">

    <style>
        /* Mengikuti tema asli Ruang Buku */

        .judul-halaman {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 14px;
            margin-bottom: 22px;
        }

        .judul-halaman p {
            margin: 7px 0 0;
            color: #52768b;
            font-size: .9rem;
            font-weight: 400;
        }

        .keterangan {
            font-size: .8rem;
            color: #52768b;
        }

        .label-kecil {
            font-size: .7rem;
            font-weight: 700;
            letter-spacing: 1.5px;
            color: #23749f;
            text-transform: uppercase;
            margin-bottom: 10px;
        }

        .statistik {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 22px;
        }

        .kartu {
            background: white;
            border: 1px solid #d3e7f3;
            border-radius: 18px;
            padding: 22px;
            box-shadow: 0 5px 20px #145b8008;
        }

        .stat-atas {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }

        .stat-label {
            font-size: .85rem;
            color: #52768b;
        }

        .stat-ikon {
            width: 36px;
            height: 36px;
            border-radius: 11px;
            background: #e3f3fc;
            color: #145b80;
            display: grid;
            place-items: center;
            font-size: 19px;
        }

        .stat-ikon.krem {
            background: #fff0ce;
            color: #8a642d;
        }

        .stat-ikon.mint {
            background: #dff8f2;
            color: #28705f;
        }

        .stat-nilai {
            font: 700 clamp(1.5rem, 3vw, 2.1rem)
                  Georgia, serif;
            color: #123e59;
            margin: 16px 0 8px;
        }

        .panel-uji {
            background: linear-gradient(
                125deg,
                #ffffff,
                #eaf7ff
            );
            margin-bottom: 22px;
        }

        .panel-uji p {
            color: #52768b;
            font-size: .9rem;
            line-height: 1.7;
            font-weight: 400;
        }

        .kolom-index {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 16px 0;
        }

        .kolom-index code {
            background: #e3f3fc;
            color: #145b80;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: .8rem;
            border: 1px solid #cce6f5;
        }

        .form-benchmark {
            background: transparent;
            border: 0;
            padding: 0;
            margin-top: 20px;
            max-width: none;
        }

        .form-benchmark button {
            padding: 12px 20px;
        }

        .form-benchmark button:disabled {
            opacity: .65;
            cursor: wait;
        }

        .aman {
            display: inline-block;
            background: #dff8f2;
            color: #28705f;
            border-radius: 8px;
            padding: 7px 10px;
            font-size: .75rem;
            font-weight: 650;
        }

        .panel-kosong {
            text-align: center;
            padding: 45px 24px;
            margin-bottom: 22px;
        }

        .ikon-kosong {
            display: grid;
            place-items: center;
            margin: 0 auto 18px;
            width: 65px;
            height: 65px;
            border-radius: 20px;
            background: #e3f3fc;
            font-size: 30px;
        }

        .panel-kosong p {
            font-size: .9rem;
            color: #52768b;
            font-weight: 400;
            line-height: 1.7;
        }

        .bagian {
            margin-bottom: 22px;
        }

        .kepala-panel {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }

        .kepala-panel h2 {
            font-size: 1.2rem;
        }

        .kepala-panel p {
            font-size: .8rem;
            font-weight: 400;
            color: #52768b;
            margin: 6px 0 0;
        }

        .grid-grafik {
            display: grid;
            grid-template-columns: 1.7fr 1fr;
            gap: 18px;
            margin-bottom: 22px;
        }

        .legenda {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            font-size: .8rem;
            color: #52768b;
        }

        .legenda span {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .warna {
            width: 12px;
            height: 12px;
            border-radius: 4px;
        }

        .warna-off {
            background: #e3b879;
        }

        .warna-on {
            background: #23749f;
        }

        .grup-grafik {
            margin: 23px 0;
        }

        .nama-operasi {
            font-size: .85rem;
            font-weight: 700;
            color: #145b80;
            margin-bottom: 10px;
        }

        .baris-grafik {
            display: grid;
            grid-template-columns: 30px 1fr 85px;
            align-items: center;
            gap: 10px;
            margin: 9px 0;
            font-size: .75rem;
            color: #52768b;
        }

        .jalur {
            background: #edf5fa;
            height: 19px;
            border-radius: 6px;
            overflow: hidden;
        }

        .batang {
            height: 100%;
            border-radius: 6px;
            transform-origin: left;
            animation: muncul .7s ease-out;
        }

        .batang-off {
            background: linear-gradient(
                90deg, #f2d5a5, #e3b879
            );
        }

        .batang-on {
            background: linear-gradient(
                90deg, #82c5e5, #23749f
            );
        }

        @keyframes muncul {
            from { transform: scaleX(0); }
            to { transform: scaleX(1); }
        }

        .nilai-grafik {
            text-align: right;
            font-weight: 650;
            font-variant-numeric: tabular-nums;
        }

        .panel-insight {
            background: linear-gradient(
                145deg,
                #dff4ff,
                #c6e8fa
            );
            border-color: #bbdef2;
        }

        .panel-insight h2 {
            font-size: 1.2rem;
        }

        .rasio {
            font: 700 3.3rem Georgia, serif;
            color: #145b80;
            margin: 25px 0 12px;
        }

        .panel-insight p {
            color: #315a73;
            font-size: .85rem;
            line-height: 1.8;
            font-weight: 400;
        }

        .panel-insight hr {
            border: 0;
            border-top: 1px solid #b4d9ec;
            margin: 22px 0;
        }

        .tabel-benchmark {
            overflow-x: auto;
            border: 1px solid #d3e7f3;
            border-radius: 12px;
        }

        .tabel-benchmark table {
            min-width: 640px;
            font-size: .85rem;
        }

        .tabel-monitor table {
            min-width: 800px;
        }

        .operasi {
            font-weight: 700;
            color: #145b80;
        }

        .status {
            display: inline-block;
            border-radius: 7px;
            padding: 6px 10px;
            font-size: .75rem;
            font-weight: 650;
        }

        .status-on,
        .lebih-cepat {
            background: #dff8f2;
            color: #246b56;
        }

        .status-off,
        .lebih-lambat {
            background: #fff0ce;
            color: #8a642d;
        }

        .sql-item {
            border: 1px solid #cce6f5;
            border-radius: 12px;
            margin-bottom: 12px;
            overflow: hidden;
        }

        .sql-item:last-child {
            margin-bottom: 0;
        }

        .sql-item summary {
            padding: 15px;
            background: #eff8ff;
            color: #145b80;
            cursor: pointer;
            font-size: .85rem;
            font-weight: 650;
        }

        .sql-item summary:hover {
            background: #d9effc;
        }

        .sql-isi {
            padding: 16px;
        }

        .sql-isi h3 {
            font-size: .75rem;
            color: #52768b;
            letter-spacing: 1px;
            margin: 12px 0 8px;
        }

        .sql-isi pre {
            background: #f0f8fd;
            color: #17364d;
            border: 1px solid #d3e7f3;
            border-radius: 9px;
            padding: 16px;
            overflow: auto;
            max-height: 350px;
            font-size: .8rem;
            line-height: 1.7;
        }

        .analisis-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 14px;
        }

        .analisis-item {
            background: #f0f8fd;
            border: 1px solid #d3e7f3;
            border-radius: 12px;
            padding: 18px;
        }

        .analisis-item strong {
            color: #145b80;
            font-size: .9rem;
        }

        .analisis-item p {
            color: #52768b;
            font-size: .85rem;
            line-height: 1.7;
            margin-bottom: 0;
        }

        .catatan {
            padding: 20px;
            background: #e3f3fc;
            border: 1px solid #cce6f5;
            border-radius: 14px;
            color: #315a73;
            font-size: .85rem;
            line-height: 1.8;
        }

        .pesan-error {
            background: #fff0f0;
            border: 1px solid #efcaca;
            color: #a32f42;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 20px;
        }

        .footer-uji {
            text-align: center;
            color: #52768b;
            font-size: .75rem;
            line-height: 1.8;
            margin-top: 28px;
        }

        @media (max-width: 900px) {
            .statistik {
                grid-template-columns: repeat(2, 1fr);
            }

            .grid-grafik {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .kartu {
                padding: 16px;
            }

            .statistik {
                gap: 10px;
            }

            .stat-ikon {
                display: none;
            }

            .analisis-grid {
                grid-template-columns: 1fr;
            }

            .baris-grafik {
                grid-template-columns: 25px 1fr 70px;
                gap: 6px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .batang {
                animation: none;
            }
        }
    </style>
</head>

<body>

    <!-- Banner asli Ruang Buku -->
    <header class="banner">
        <div>
            <h1>Ruang Buku</h1>

            <p>
                Analisis performa indexing
                database penjualan buku.
            </p>

            <a class="tombol" href="/">
                ← Kembali ke daftar transaksi
            </a>
        </div>

        <div class="rak-buku" aria-hidden="true">
            <span class="buku buku-novel">Novel</span>
            <span class="buku buku-komik">Komik</span>
            <span class="buku buku-sejarah">Sejarah</span>
        </div>
    </header>

    <main>

        <div class="judul-halaman">
            <div>
                <div class="label-kecil">
                    PostgreSQL Performance Lab
                </div>

                <h2>Pengujian Indexing</h2>

                <p>
                    Bandingkan performa database sebelum
                    dan sesudah composite index.
                </p>
            </div>

            <span class="aman">
                ✓ Pengujian tabel sementara
            </span>
        </div>

        <!-- Kartu statistik -->
        <section class="statistik">

            <article class="kartu">
                <div class="stat-atas">
                    <span class="stat-label">
                        Total transaksi
                    </span>

                    <span class="stat-ikon">▤</span>
                </div>

                <div class="stat-nilai">
                    <?= $jumlahData !== null
                        ? angka($jumlahData, 0)
                        : '—' ?>
                </div>

                <span class="keterangan">
                    Dataset penjualan buku
                </span>
            </article>

            <article class="kartu">
                <div class="stat-atas">
                    <span class="stat-label">
                        Jenis index
                    </span>

                    <span class="stat-ikon krem">◇</span>
                </div>

                <div class="stat-nilai">B-Tree</div>

                <span class="keterangan">
                    Composite index · 3 kolom
                </span>
            </article>

            <article class="kartu">
                <div class="stat-atas">
                    <span class="stat-label">
                        Query benchmark
                    </span>

                    <span class="stat-ikon">⌁</span>
                </div>

                <div class="stat-nilai">
                    <?= $hasil ? '8 / 8' : '0 / 8' ?>
                </div>

                <span class="keterangan">
                    4 operasi × 2 kondisi
                </span>
            </article>

            <article class="kartu">
                <div class="stat-atas">
                    <span class="stat-label">
                        Efisiensi SELECT
                    </span>

                    <span class="stat-ikon mint">↗</span>
                </div>

                <div class="stat-nilai">
                    <?= $efisiensi !== null
                        ? angka($efisiensi, 2) . '%'
                        : '—' ?>
                </div>

                <span class="keterangan">
                    Perubahan execution time
                </span>
            </article>

        </section>

        <!-- Kontrol benchmark -->
        <section class="kartu panel-uji">

            <div class="label-kecil">
                Benchmark Configuration
            </div>

            <h2>Composite B-Tree Index</h2>

            <p>
                Pengujian dilakukan terhadap empat
                operasi SQL, yaitu SELECT, INSERT,
                UPDATE, dan DELETE menggunakan
                kondisi composite index OFF dan ON.
            </p>

            <div class="kolom-index">
                <code>genre_buku</code>
                <code>jumlah_terjual</code>
                <code>tanggal_penjualan</code>
            </div>

            <form method="post"
                  action="/uji-index.php"
                  class="form-benchmark"
                  onsubmit="
                    const btn = this.querySelector('button');
                    btn.disabled = true;
                    btn.textContent = 'Sedang menguji...';
                  ">

                <input type="hidden"
                       name="csrf"
                       value="<?= tampil($_SESSION['csrf']) ?>">

                <button type="submit">
                    ▶ Jalankan Benchmark
                </button>

            </form>

        </section>

        <?php if ($pesan !== ''): ?>

            <div class="pesan-error" role="alert">
                <?= tampil($pesan) ?>
            </div>

        <?php endif; ?>

        <?php if (!$hasil): ?>

            <section class="kartu panel-kosong">

                <div class="ikon-kosong">▥</div>

                <h2>Belum ada hasil pengujian</h2>

                <p>
                    Klik tombol Jalankan Benchmark
                    untuk melihat grafik performa,
                    perbandingan execution time,
                    dan execution plan PostgreSQL.
                </p>

            </section>

        <?php else: ?>

            <!-- Grafik perbandingan -->
            <section class="grid-grafik">

                <article class="kartu">

                    <div class="kepala-panel">
                        <div>
                            <h2>Grafik Performa Query</h2>

                            <p>
                                Perbandingan execution time
                                dalam milidetik.
                            </p>
                        </div>
                    </div>

                    <div class="legenda">

                        <span>
                            <i class="warna warna-off"></i>
                            Index OFF
                        </span>

                        <span>
                            <i class="warna warna-on"></i>
                            Index ON
                        </span>

                    </div>

                    <?php foreach ($hasil as $op => $mode): ?>

                        <?php
                        $off = $mode['OFF']['execution'];
                        $on = $mode['ON']['execution'];

                        $maks = max($off, $on, 0.000001);

                        $lebarOff = ($off / $maks) * 100;
                        $lebarOn = ($on / $maks) * 100;
                        ?>

                        <div class="grup-grafik">

                            <div class="nama-operasi">
                                <?= tampil($op) ?>
                            </div>

                            <div class="baris-grafik">

                                <span>OFF</span>

                                <div class="jalur">
                                    <div
                                        class="batang batang-off"
                                        style="width: <?= $lebarOff ?>%">
                                    </div>
                                </div>

                                <span class="nilai-grafik">
                                    <?= angka($off) ?> ms
                                </span>

                            </div>

                            <div class="baris-grafik">

                                <span>ON</span>

                                <div class="jalur">
                                    <div
                                        class="batang batang-on"
                                        style="width: <?= $lebarOn ?>%">
                                    </div>
                                </div>

                                <span class="nilai-grafik">
                                    <?= angka($on) ?> ms
                                </span>

                            </div>

                        </div>

                    <?php endforeach; ?>

                    <p class="keterangan">
                        Setiap operasi menggunakan skala
                        grafik tersendiri agar perbandingan
                        ON dan OFF terlihat jelas.
                    </p>

                </article>

                <!-- Ringkasan performa -->
                <aside class="kartu panel-insight">

                    <div class="label-kecil">
                        Performance Insight
                    </div>

                    <h2>Rasio Performa SELECT</h2>

                    <div class="rasio">
                        <?= $rasio !== null
                            ? angka($rasio, 2) . '×'
                            : '—' ?>
                    </div>

                    <p>
                        Rasio waktu eksekusi tanpa composite
                        index dibandingkan dengan waktu
                        eksekusi menggunakan composite index.
                    </p>

                    <hr>

                    <h2>Index yang Diuji</h2>

                    <div class="kolom-index">
                        <code>genre_buku</code>
                        <code>jumlah_terjual</code>
                        <code>tanggal_penjualan</code>
                    </div>

                    <hr>

                    <h2>Keamanan Data</h2>

                    <p>
                        Seluruh pengujian dilakukan pada
                        temporary table. Primary key tetap
                        aktif dan transaksi asli tidak diubah.
                    </p>

                </aside>

            </section>

            <!-- Tabel hasil benchmark -->
            <section class="kartu bagian">

                <div class="kepala-panel">

                    <div>
                        <h2>Hasil Pengujian Indexing</h2>

                        <p>
                            Ringkasan execution time
                            empat operasi SQL.
                        </p>
                    </div>

                    <span class="keterangan">
                        <?= tampil($waktuUji) ?>
                    </span>

                </div>

                <div class="tabel-benchmark">

                    <table>

                        <thead>
                            <tr>
                                <th>Operasi</th>
                                <th>Index OFF (ms)</th>
                                <th>Index ON (ms)</th>
                                <th>Selisih (ms)</th>
                                <th>Perubahan</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($hasil as $op => $mode): ?>

                            <?php
                            $off = $mode['OFF']['execution'];
                            $on = $mode['ON']['execution'];

                            $selisih = $off - $on;

                            $persen = $off > 0
                                ? ($selisih / $off) * 100
                                : null;
                            ?>

                            <tr>

                                <td class="operasi">
                                    <?= tampil($op) ?>
                                </td>

                                <td><?= angka($off) ?></td>

                                <td><?= angka($on) ?></td>

                                <td><?= angka($selisih) ?></td>

                                <td>

                                    <?php if ($persen === null): ?>

                                        Tidak terukur

                                    <?php elseif ($persen > 0): ?>

                                        <span class="status lebih-cepat">
                                            ↓ <?= angka($persen, 2) ?>%
                                            lebih singkat
                                        </span>

                                    <?php elseif ($persen < 0): ?>

                                        <span class="status lebih-lambat">
                                            ↑ <?= angka(abs($persen), 2) ?>%
                                            lebih lama
                                        </span>

                                    <?php else: ?>

                                        Tidak berubah

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <!-- Monitor performa -->
            <section class="kartu bagian">

                <div class="kepala-panel">
                    <div>
                        <h2>Monitor Performa Query</h2>

                        <p>
                            Detail delapan query pada
                            sesi benchmark terakhir.
                        </p>
                    </div>
                </div>

                <div class="tabel-benchmark tabel-monitor">

                    <table>

                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Operasi</th>
                                <th>Index</th>
                                <th>Execution Plan</th>
                                <th>Planning (ms)</th>
                                <th>Execution (ms)</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php $nomor = 1; ?>

                        <?php foreach (['OFF', 'ON'] as $status): ?>

                            <?php foreach ($hasil as $op => $mode): ?>

                                <?php $data = $mode[$status]; ?>

                                <tr>

                                    <td><?= $nomor++ ?></td>

                                    <td class="operasi">
                                        <?= tampil($op) ?>
                                    </td>

                                    <td>
                                        <span class="status <?= $status === 'ON'
                                            ? 'status-on'
                                            : 'status-off' ?>">

                                            <?= tampil($status) ?>

                                        </span>
                                    </td>

                                    <td>
                                        <?= tampil(implode(
                                            ' / ',
                                            metodeScan($data['plan'])
                                        )) ?>
                                    </td>

                                    <td>
                                        <?= angka($data['planning']) ?>
                                    </td>

                                    <td>
                                        <?= angka($data['execution']) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <!-- Live SQL Explorer -->
            <section class="kartu bagian">

                <div class="kepala-panel">

                    <div>
                        <h2>Live SQL Explorer</h2>

                        <p>
                            Query SQL dan hasil EXPLAIN
                            ANALYZE langsung dari PostgreSQL.
                        </p>
                    </div>

                </div>

                <?php foreach ($hasil as $op => $mode): ?>

                    <?php foreach ($mode as $status => $data): ?>

                        <details class="sql-item">

                            <summary>
                                <?= tampil($op) ?>
                                — Index <?= tampil($status) ?>
                                · <?= angka($data['execution']) ?> ms
                            </summary>

                            <div class="sql-isi">

                                <h3>SQL QUERY</h3>

                                <pre><?= tampil(
                                    "EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON)\n"
                                    . $data['sql']
                                ) ?></pre>

                                <h3>EXECUTION PLAN</h3>

                                <pre><?= tampil($data['detail']) ?></pre>

                            </div>

                        </details>

                    <?php endforeach; ?>

                <?php endforeach; ?>

            </section>

            <!-- Analisis indexing -->
            <section class="kartu bagian">

                <div class="kepala-panel">

                    <div>
                        <h2>Analisis Pengaruh Indexing</h2>

                        <p>
                            Manfaat dan konsekuensi
                            penggunaan composite index.
                        </p>
                    </div>

                </div>

                <div class="analisis-grid">

                    <article class="analisis-item">

                        <strong>01 — SELECT</strong>

                        <p>
                            Index dapat mempercepat pencarian
                            dengan mengurangi jumlah data
                            yang perlu diperiksa oleh database.
                        </p>

                    </article>

                    <article class="analisis-item">

                        <strong>02 — INSERT</strong>

                        <p>
                            Penambahan data baru memerlukan
                            penambahan entri pada struktur
                            index yang aktif.
                        </p>

                    </article>

                    <article class="analisis-item">

                        <strong>03 — UPDATE</strong>

                        <p>
                            Perubahan nilai pada kolom
                            terindeks dapat menambah beban
                            pemeliharaan index.
                        </p>

                    </article>

                    <article class="analisis-item">

                        <strong>04 — DELETE</strong>

                        <p>
                            PostgreSQL menandai versi baris
                            yang dihapus. Entri index yang
                            tidak diperlukan dapat dibersihkan
                            kemudian melalui VACUUM.
                        </p>

                    </article>

                </div>

            </section>

        <?php endif; ?>

        <!-- Metodologi -->
        <section class="catatan">

            <strong>Catatan Metodologi Pengujian</strong>

            <p>
                Mode OFF berarti composite index tidak
                tersedia, sedangkan mode ON berarti
                composite index tersedia. Primary key
                tetap aktif pada kedua kondisi.
            </p>

            <p>
                Setiap operasi diukur satu kali per mode.
                Mode OFF dijalankan terlebih dahulu.
                Cache, statistik tabel, urutan pengujian,
                dan kondisi server dapat memengaruhi
                waktu eksekusi.
            </p>

            <p>
                Operasi tulis tidak selalu lebih lambat
                saat index aktif. Waktu pembuatan tabel
                dan index tidak termasuk dalam hasil
                execution time query.
            </p>

            <p>
                Seluruh perubahan pengujian terjadi pada
                tabel sementara sehingga data transaksi
                asli tetap aman.
            </p>

        </section>

        <footer class="footer-uji">
            Ruang Buku — PostgreSQL Performance Lab
            <br>
            Manajemen Database Client-Server
        </footer>

    </main>

</body>
</html>
