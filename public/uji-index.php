
<?php
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$hasil = [];
$pesan = '';
$kode = 'TRX-100000';

function tampil(string $nilai): string
{
    return htmlspecialchars($nilai, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = $_POST['kode_penjualan'] ?? '';
    $kode = is_string($input) ? trim($input) : '';
    $token = $_POST['csrf'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        $pesan = 'Formulir kedaluwarsa. Silakan jalankan lagi.';
    } elseif ($kode === '' || mb_strlen($kode) > 20) {
        $pesan = 'Isi kode transaksi, maksimal 20 karakter.';
    } else {
        try {
            require_once __DIR__ . '/../koneksi.php';

            $pdo->beginTransaction();

            try {
                $pdo->exec(
                    'CREATE TEMP TABLE benchmark_penjualan ON COMMIT DROP AS
                     SELECT * FROM public.penjualan_buku'
                );

                $pdo->exec('ANALYZE benchmark_penjualan');

                $sql = 'EXPLAIN (ANALYZE, BUFFERS)
                        SELECT *
                        FROM benchmark_penjualan
                        WHERE kode_penjualan = :kode';

                $query = $pdo->prepare($sql);
                $query->execute(['kode' => $kode]);
                $hasil['Sebelum index kode transaksi'] = $query->fetchAll(PDO::FETCH_COLUMN);

                $pdo->exec(
                    'ALTER TABLE benchmark_penjualan ADD PRIMARY KEY (kode_penjualan)'
                );

                $query = $pdo->prepare($sql);
                $query->execute(['kode' => $kode]);
                $hasil['Sesudah index kode transaksi'] = $query->fetchAll(PDO::FETCH_COLUMN);

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } catch (PDOException $e) {
            $hasil = [];
            $pesan = 'Uji index gagal. Cek pesan di Terminal VS Code.';
            error_log($e->getMessage());
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Uji index | Ruang Buku</title>
    <link rel="stylesheet" href="/style.css?v=3">

    <style>
        .hasil-index {
            margin-top: 20px;
            padding: 18px;
            border: 1px solid #cce6f5;
            border-radius: 14px;
            background: white;
        }

        .hasil-index pre {
            overflow-x: auto;
            padding: 14px;
            border-radius: 8px;
            background: #eff8ff;
            color: #17364d;
        }
    </style>
</head>
<body>
    <main>
        <h1>Uji index</h1>
        <p>Bandingkan pencarian kode transaksi sebelum dan sesudah index dibuat.</p>

        <form method="post" action="/uji-index.php">
            <input type="hidden" name="csrf" value="<?= tampil($_SESSION['csrf']) ?>">

            <label for="kode_penjualan">Kode transaksi</label>
            <input
                id="kode_penjualan"
                name="kode_penjualan"
                value="<?= tampil($kode) ?>"
                placeholder="Contoh: TRX-100000"
                maxlength="20"
                required
            >

            <div class="aksi-form">
                <button type="submit">Bandingkan performa</button>
                <a href="/">Kembali ke daftar</a>
            </div>
        </form>

        <?php if ($pesan !== ''): ?>
            <p role="alert"><?= tampil($pesan) ?></p>
        <?php endif; ?>

        <?php if ($hasil): ?>
            <p>Kode yang diuji: <strong><?= tampil($kode) ?></strong></p>

            <?php foreach ($hasil as $judul => $rencana): ?>
                <section class="hasil-index">
                    <h2><?= tampil($judul) ?></h2>
                    <pre><?= tampil(implode("\n", $rencana)) ?></pre>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</body>
</html>
