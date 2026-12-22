
<?php

function catatPerforma(
    PDO $pdo,
    string $operasi,
    ?string $kodePenjualan,
    float $durasi,
    string $status,
    string $keterangan = ''
): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO public.log_performa (
                operasi,
                kode_penjualan,
                durasi_ms,
                status,
                keterangan
            ) VALUES (
                :operasi,
                :kode,
                :durasi,
                :status,
                :keterangan
            )
        ");

        $stmt->execute([
            'operasi' => $operasi,
            'kode' => $kodePenjualan,
            'durasi' => $durasi,
            'status' => $status,
            'keterangan' => $keterangan
        ]);

    } catch (Throwable $e) {
        error_log(
            'Monitoring gagal: ' . $e->getMessage()
        );
    }
}
