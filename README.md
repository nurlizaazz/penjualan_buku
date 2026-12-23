
<div align="center">

# 📚 RUANG BUKU

### Implementasi Indexing dan Monitoring Performa Database PostgreSQL pada Sistem Penjualan Buku

![PHP](https://img.shields.io/badge/PHP-Native-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-14-4169E1?logo=postgresql&logoColor=white)
![Ubuntu](https://img.shields.io/badge/Ubuntu-22.04-E95420?logo=ubuntu&logoColor=white)
![Apache](https://img.shields.io/badge/Apache-Web_Server-D22128?logo=apache&logoColor=white)
![Cloudflare](https://img.shields.io/badge/Cloudflare-Tunnel-F38020?logo=cloudflare&logoColor=white)

**100.000 Records · CRUD System · Composite Index · Performance Monitoring**

</div>

---

## 📖 Deskripsi Project

Ruang Buku merupakan aplikasi berbasis web untuk mengelola transaksi penjualan buku menggunakan PHP Native dan PostgreSQL.

Project ini dikembangkan untuk mengimplementasikan teknik indexing pada database dengan 100.000 record serta menganalisis pengaruh penggunaan composite index terhadap performa operasi SELECT, INSERT, UPDATE, dan DELETE.

Aplikasi dilengkapi dengan fitur benchmark indexing, monitoring aktivitas CRUD, serta deployment menggunakan Ubuntu Server, Apache2, dan Cloudflare Tunnel.

---

## 🎯 Tujuan Project

- Mengimplementasikan database dengan 100.000 record.
- Menerapkan primary key dan composite index.
- Mengembangkan aplikasi CRUD berbasis web.
- Menganalisis performa query sebelum dan sesudah penggunaan composite index.
- Melakukan monitoring aktivitas database.
- Melakukan deployment aplikasi pada Ubuntu Server.
- Menyediakan akses publik melalui HTTPS.

---

## 🛠️ Teknologi yang Digunakan

| Teknologi | Kegunaan |
|---|---|
| PHP Native | Backend aplikasi |
| HTML dan CSS | Antarmuka website |
| PostgreSQL 14 | Database management system |
| PDO | Koneksi PHP dengan PostgreSQL |
| Ubuntu Server 22.04 LTS | Server aplikasi dan database |
| Apache2 | Web server |
| VirtualBox | Virtualisasi server |
| DataGrip | Pengelolaan database |
| Visual Studio Code | Pengembangan aplikasi |
| Git dan GitHub | Version control |
| Cloudflare Tunnel | Akses publik melalui HTTPS |

---

## 🏗️ Arsitektur Sistem

```mermaid
flowchart TD
    A[Browser Pengguna] -->|HTTPS| B[Cloudflare Tunnel]

    subgraph Ubuntu Server - VirtualBox
        C[Cloudflared]
        D[Apache2]
        E[PHP Native dan PDO]
        F[(PostgreSQL - db_buku)]
        J[Source Code Aplikasi]

        C --> D
        D --> E
        E --> F
        J -->|Deployment| D
    end

    B --> C
    G[DataGrip - MacBook] -->|Port 5432| F
    H[VS Code - MacBook] -->|Git Push| I[GitHub Repository]
    I -->|Git Pull| J
```

Aplikasi dikembangkan menggunakan macOS dan di-deploy pada Ubuntu Server melalui VirtualBox.

Apache2 menjalankan aplikasi PHP yang terhubung dengan PostgreSQL melalui PDO. Cloudflare Tunnel menyediakan akses publik melalui HTTPS.

---

## 🖼️ Tampilan dan Fitur Aplikasi

### 1. Dashboard Ruang Buku

Halaman utama menampilkan 100.000 transaksi penjualan buku dengan fitur pencarian berdasarkan genre, jumlah terjual, dan tanggal transaksi.

Pagination digunakan untuk menampilkan 25 record per halaman.

<div align="center">
    <img src="image/dashboard.png" alt="Dashboard Ruang Buku" width="95%">
</div>

### 2. Create, Read, Update, Delete (CRUD)

Aplikasi mendukung penambahan, pembacaan, perubahan, dan penghapusan transaksi penjualan buku.

Total harga dihitung secara otomatis berdasarkan jumlah buku terjual dan harga satuan.

<table>
    <tr>
        <th width="33%">Tambah Transaksi</th>
        <th width="33%">Edit Transaksi</th>
        <th width="33%">Hapus Transaksi</th>
    </tr>
    <tr>
        <td align="center">
            <img src="image/tambah-transaksi.png" alt="Tambah Transaksi" width="100%">
        </td>
        <td align="center">
            <img src="image/edit-transaksi.png" alt="Edit Transaksi" width="100%">
        </td>
        <td align="center">
            <img src="image/hapus-transaksi.png" alt="Hapus Transaksi" width="100%">
        </td>
    </tr>
</table>

### 3. Benchmark Indexing

Fitur benchmark digunakan untuk membandingkan waktu eksekusi operasi SELECT, INSERT, UPDATE, dan DELETE dalam kondisi composite index ON dan OFF.

<div align="center">
    <img src="image/grafik-benchmark.png" alt="Grafik Benchmark Indexing" width="95%">
</div>

### 4. Monitor Performa Query

Menampilkan hasil pengujian indexing, planning time, execution time, execution plan, dan persentase perubahan performa query.

<div align="center">
    <img src="image/benchmark.png" alt="Monitor Performa Query" width="95%">
</div>

### 5. Live CRUD Monitor

Fitur monitoring mencatat aktivitas CRUD yang dilakukan melalui aplikasi.

Informasi yang ditampilkan meliputi:

- Jenis operasi database.
- Waktu aktivitas.
- Kode transaksi.
- Durasi operasi.
- Status keberhasilan.
- Detail perubahan data.
- Statistik aktivitas CRUD.
- Filter operasi dan status.
- Auto refresh setiap 10 detik.

<div align="center">
    <img src="image/live-monitor.png" alt="Live CRUD Monitor" width="95%">
</div>

---

## 🗄️ Struktur Database

Nama database: `db_buku`

### Tabel penjualan_buku

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| kode_penjualan | VARCHAR | Primary key |
| kode_buku | VARCHAR | Kode buku |
| judul_buku | VARCHAR | Judul buku |
| genre_buku | VARCHAR | Genre buku |
| jumlah_terjual | INTEGER | Jumlah buku terjual |
| harga_satuan | INTEGER | Harga satuan |
| tanggal_penjualan | DATE | Tanggal transaksi |
| total_harga | BIGINT | Total harga transaksi |

Jumlah data utama: **100.000 record**.

### Tabel log_performa

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| id_log | BIGSERIAL | Primary key log |
| waktu | TIMESTAMPTZ | Waktu aktivitas |
| operasi | VARCHAR | Jenis operasi CRUD |
| kode_penjualan | VARCHAR | Kode transaksi |
| durasi_ms | DOUBLE PRECISION | Durasi dalam milidetik |
| status | VARCHAR | Status aktivitas |
| keterangan | TEXT | Detail aktivitas |

Tabel `log_performa` digunakan untuk menyimpan riwayat monitoring aktivitas database.

---

## 🔍 Implementasi Indexing

### Primary Key Index

Primary key pada kolom `kode_penjualan` menghasilkan unique B-tree index bernama:

```text
penjualan_buku_pkey
```

Index ini digunakan untuk menjaga keunikan kode transaksi dan mendukung pencarian berdasarkan kode penjualan.

### Composite Index

Composite index diterapkan pada tiga kolom yang digunakan dalam fitur pencarian.

```sql
CREATE INDEX idx_penjualan_pencarian
ON public.penjualan_buku
USING btree (
    genre_buku,
    jumlah_terjual,
    tanggal_penjualan
);
```

### Query Pengujian

```sql
SELECT *
FROM public.penjualan_buku
WHERE genre_buku = 'Novel'
AND jumlah_terjual = 5
AND tanggal_penjualan >= '2026-01-01';
```

Analisis execution plan dilakukan menggunakan:

```sql
EXPLAIN (ANALYZE, BUFFERS)
SELECT *
FROM public.penjualan_buku
WHERE genre_buku = 'Novel'
AND jumlah_terjual = 5
AND tanggal_penjualan >= '2026-01-01';
```

---

## 📊 Hasil Pengujian Indexing

Pengujian dilakukan pada 23 Desember 2026 melalui aplikasi yang diakses menggunakan Cloudflare Tunnel.

| Operasi | Index OFF (ms) | Index ON (ms) | Penurunan Waktu |
|---|---:|---:|---:|
| SELECT | 18,878 | 1,280 | 93,22% |
| INSERT | 0,108 | 0,073 | 32,41% |
| UPDATE | 0,416 | 0,074 | 82,21% |
| DELETE | 0,039 | 0,023 | 41,03% |

### Perbandingan Execution Plan

| Kondisi | Execution Plan SELECT |
|---|---|
| Index OFF | Sequential Scan |
| Index ON | Bitmap Heap Scan / Bitmap Index Scan |

<div align="center">

### Hasil Utama Pengujian SELECT

| Sebelum Indexing | Sesudah Indexing | Penurunan Waktu |
|:---:|:---:|:---:|
| **18,878 ms** | **1,280 ms** | **93,22%** |

**Rasio percepatan: sekitar 14,75 kali.**

</div>

### Metode Pengujian

Benchmark menggunakan tabel sementara yang berisi salinan 100.000 record transaksi.

Primary key tetap aktif pada kedua kondisi pengujian. Composite index tidak tersedia pada kondisi OFF dan ditambahkan pada kondisi ON.

Metode ini digunakan agar pengujian tidak mengubah data maupun index pada tabel utama.

Hasil benchmark merupakan satu sesi pengujian. Performa dapat dipengaruhi oleh cache, urutan pengujian, kondisi server, dan karakteristik query.

Indexing tidak selalu mempercepat operasi INSERT, UPDATE, dan DELETE karena terdapat biaya pemeliharaan index.

---

## 📈 Hasil Pengujian CRUD Online

Pengujian dilakukan melalui website yang diakses menggunakan Cloudflare Tunnel.

| Operasi | ID Log | Durasi | Status |
|---|---:|---:|---|
| SELECT | 41 | 12,794 ms | Berhasil |
| INSERT | 43 | 5,086 ms | Berhasil |
| UPDATE | 46 | 4,693 ms | Berhasil |
| DELETE | 49 | 5,983 ms | Berhasil |

Durasi tersebut merupakan waktu operasi database yang diukur oleh aplikasi, bukan keseluruhan waktu akses melalui internet.

### Verifikasi Akhir Database

| Pemeriksaan | Hasil |
|---|---|
| Total record | 100.000 |
| Primary key | Tersedia |
| Composite index | Tersedia |
| Sisa transaksi pengujian | 0 |

Seluruh operasi CRUD berhasil dilakukan melalui akses publik. Setelah pengujian selesai, jumlah transaksi kembali menjadi 100.000 record.

---

## 📁 Struktur Project

```text
penjualan_buku/
├── image/
│   ├── dashboard.png
│   ├── tambah-transaksi.png
│   ├── edit-transaksi.png
│   ├── hapus-transaksi.png
│   ├── grafik-benchmark.png
│   ├── benchmark.png
│   └── live-monitor.png
├── public/
│   ├── index.php
│   ├── tambah.php
│   ├── edit.php
│   ├── hapus.php
│   ├── uji-index.php
│   ├── monitor-crud.php
│   └── style.css
├── koneksi.php
├── monitor.php
├── .gitignore
└── README.md
```

---

## 🚀 Cara Menjalankan Aplikasi

### 1. Persyaratan Sistem

- PHP 8.1 atau versi kompatibel.
- Ekstensi PDO PostgreSQL.
- Ekstensi mbstring.
- PostgreSQL.
- Git.

### 2. Clone Repository

```bash
git clone https://github.com/nurlizaazz/penjualan_buku.git
cd penjualan_buku
```

Repository bersifat private sehingga diperlukan hak akses yang sesuai.

### 3. Persiapan Database

Siapkan database `db_buku`, tabel transaksi, tabel monitoring, data transaksi, index, dan hak akses pengguna database.

Database harus disiapkan secara terpisah karena repository belum menyertakan file SQL instalasi lengkap.

### 4. Konfigurasi Environment Variable

```bash
export DB_HOST=localhost
export DB_USER=nama_pengguna
```

Untuk Bash:

```bash
read -rsp "Password PostgreSQL: " DB_PASSWORD
echo
export DB_PASSWORD
```

Untuk Zsh pada macOS:

```zsh
read -s "DB_PASSWORD?Password PostgreSQL: "
echo
export DB_PASSWORD
```

Sesuaikan `DB_HOST` dengan alamat server PostgreSQL apabila database berada pada server yang berbeda.

### 5. Jalankan Website

```bash
php -S localhost:8000 -t public
```

Buka browser:

```text
http://localhost:8000
```

PHP built-in server digunakan untuk pengembangan lokal.

---

## 🌐 Deployment dan Cloudflare Tunnel

Aplikasi di-deploy pada Ubuntu Server menggunakan Apache2 dengan document root yang diarahkan ke folder `public`.

Cloudflare Quick Tunnel digunakan untuk menyediakan akses publik melalui HTTPS.

```bash
cloudflared tunnel \
  --protocol http2 \
  --edge-ip-version 4 \
  --http-host-header localhost \
  --url http://127.0.0.1:80
```

URL publik dihasilkan secara otomatis dan dapat berubah ketika tunnel dijalankan ulang.

Akses publik telah diuji melalui MacBook dan smartphone menggunakan jaringan seluler.

Quick Tunnel digunakan untuk demonstrasi dan pengujian, bukan deployment produksi permanen.

---

## 🔐 Keamanan Aplikasi

- PDO prepared statements.
- Validasi input pengguna.
- CSRF token pada operasi perubahan data.
- Environment variable untuk konfigurasi database.
- File koneksi berada di luar document root.
- Hak akses database sesuai kebutuhan aplikasi.
- Repository GitHub bersifat private.

Website demonstrasi tidak menggunakan autentikasi pengguna. Oleh karena itu, Cloudflare Tunnel hanya diaktifkan ketika diperlukan untuk pengujian atau presentasi.

---

## 📝 Kesimpulan

Implementasi composite index pada PostgreSQL dapat meningkatkan efisiensi pencarian data pada tabel dengan 100.000 record.

Berdasarkan hasil pengujian, waktu eksekusi SELECT menurun dari 18,878 ms menjadi 1,280 ms atau sebesar 93,22%.

Aplikasi Ruang Buku berhasil mengintegrasikan sistem CRUD, benchmark indexing, monitoring aktivitas database, deployment Ubuntu Server, serta akses publik melalui Cloudflare Tunnel.

Hasil pengujian menunjukkan bahwa pemilihan index yang sesuai dengan karakteristik query berperan penting dalam optimasi performa database.

---

## 👩‍💻 Pengembang

**Nurliza**

Project Akademik — Manajemen Basis Data

---

<div align="center">

### 📚 Ruang Buku

Database Indexing and CRUD Performance Monitoring

**PHP Native · PostgreSQL · Ubuntu Server · Cloudflare**

</div>
