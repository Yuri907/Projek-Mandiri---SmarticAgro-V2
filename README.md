# Smartic Agro - Monitoring Geospasial Pertanian

Aplikasi web berbasis Laravel untuk memantau data telemetri sensor pertanian dan sebaran koordinat pengambilan sampel secara read-only. Aplikasi ini membaca data sensor langsung dari PostgreSQL (atau mode demo lokal untuk pengembangan) dan menampilkannya dalam dua halaman utama: peta pemantauan geospasial dan penjelajah data mentah.

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Tech Stack](#tech-stack)
- [Struktur Proyek](#struktur-proyek)
- [Persyaratan Sistem](#persyaratan-sistem)
- [Setup Lokal](#setup-lokal)
- [Konfigurasi Environment](#konfigurasi-environment)
- [Skema Tabel PostgreSQL](#skema-tabel-postgresql)
- [Deployment ke VPS (Nginx + PHP-FPM)](#deployment-ke-vps-nginx--php-fpm)
- [Referensi API](#referensi-api)
- [Pengujian](#pengujian)

---

## Fitur Utama

### 1. Dashboard Peta Geospasial (`/`)
- **Peta Interaktif Leaflet**: Mendukung tiga pilihan basemap (Peta Jalan dari OpenStreetMap, Satelit dari Esri World Imagery, dan Hybrid).
- **Tiga Mode Visualisasi**:
  - **Sebaran**: Menampilkan seluruh titik lokasi sampel berukuran adaptif terhadap level zoom, dilengkapi lapisan heatmap kepadatan.
  - **Detail**: Marker interaktif dengan pengelompokan otomatis (marker cluster) dan spiderfy untuk memeriksa sampel yang berada di koordinat berdekatan.
  - **Radius**: Visualisasi lingkaran jangkauan jarak (dalam meter) pada titik terpilih atau seluruh titik.
- **Kartu Telemetri Terkini**: Menampilkan pembacaan terbaru untuk 8 kelompok metrik (Suhu Tanah, Kelembapan Tanah, pH Tanah, NPK Tanah [Nitrogen, Fosfor, Kalium], EC Tanah, Suhu Udara, Kelembapan Udara, serta Ketinggian dan koordinat GPS).
- **Pembaruan Berkala Otomatis**: Melakukan polling ke endpoint overview setiap 10 detik (dapat diubah lewat `.env`) untuk memperbarui angka kartu dan titik peta tanpa memuat ulang halaman.
- **Mode Layar Penuh**: Tombol full screen pada toolbar peta untuk inspeksi area lahan lebih leluasa.

### 2. Penjelajah Data Mentah (`/raw-data`)
- **Tabel 15 Parameter**: Menampilkan seluruh riwayat pengukuran lengkap dengan kolom waktu terima (`Asia/Jakarta` / WIB) yang menempel di sisi kiri saat digulir horizontal.
- **Pencarian dan Filter Waktu**: Pencarian berdasarkan `device_id` atau `sample_id`, serta filter cepat untuk `Semua Data`, `Hari Ini`, dan `7 Hari Terakhir`.
- **Paginasi Server-Side**: Pilihan jumlah baris per halaman (`25`, `50`, atau `100`).
- **Ekspor Data**: Unduh data sesuai filter aktif dalam format **CSV** (streaming) atau **XLSX** (batas default maksimal 50.000 baris).

---

## Tech Stack

- **Backend**: PHP 8.2+ (target produksi PHP 8.3), Laravel 12
- **Database Sensor**: PostgreSQL (`sensor_pgsql`, koneksi read-only) atau fixture lokal untuk mode demo
- **Frontend**: Laravel Blade, Tailwind CSS v4, Alpine.js 3
- **Pemetaan**: Leaflet 1.9, `leaflet.markercluster`, `leaflet.heat`
- **Ikon & Bundler**: Lucide Icons, Vite 8
- **Web Server Produksi**: Nginx + PHP-FPM

---

## Struktur Proyek

```text
├── app/
│   ├── Domain/Sensors/
│   │   ├── Contracts/          # Interface SensorReadRepository
│   │   ├── DTOs/               # SensorReading, MapPoint
│   │   ├── Services/           # ExportService (CSV & XLSX)
│   │   └── Support/            # DateRange, XlsxWriter
│   ├── Http/
│   │   ├── Controllers/        # DashboardController, RawDataPageController, & Api/*
│   │   └── Requests/           # Validasi query parameter API
│   └── Infrastructure/Sensors/ # PostgresSensorRepository, DemoSensorRepository, Pps2SchemaMap
├── config/
│   ├── cors.php                # Konfigurasi CORS untuk endpoint /api/*
│   ├── database.php            # Konfigurasi koneksi default & sensor_pgsql
│   └── sensors.php             # Pengaturan sumber data, polling, peta, timezone, & tabel PostgreSQL
├── deploy/
│   ├── nginx/                  # Konfigurasi Virtual Host Nginx (port 58051)
│   ├── systemd/                # Opsional unit service jika dijalankan via artisan serve
│   └── setup-vps.sh            # Skrip instalasi otomatis Nginx, PHP-FPM, UFW, dan cache Laravel
├── public/build/               # Aset Vite terkompilasi (siap pakai di server tanpa Node.js)
├── resources/
│   ├── css/app.css             # Styling Tailwind CSS v4 & komponen glassmorphism
│   ├── js/                     # monitoring-map.js, sensor-polling.js, raw-data.js
│   └── views/                  # layouts/app.blade.php, pages/dashboard.blade.php, pages/raw-data.blade.php
├── routes/
│   ├── web.php                 # Route halaman "/" dan "/raw-data"
│   └── api.php                 # Route API read-only "/api/v1/monitoring/*"
└── tests/                      # Unit & Feature test PHPUnit
```

---

## Persyaratan Sistem

### Pengembangan Lokal
- PHP >= 8.2 dengan ekstensi: `pdo_pgsql`, `pgsql`, `pdo_sqlite`, `mbstring`, `xml`, `curl`, `zip`
- Composer 2.x
- Node.js >= 20 dan pnpm (atau npm)
- Akses ke PostgreSQL (jika menggunakan `SENSOR_DATA_SOURCE=postgres`)

### Server Produksi (VPS Ubuntu 22.04 / 24.04)
- Nginx
- PHP 8.3 FPM beserta `php8.3-pgsql`, `php8.3-mbstring`, `php8.3-xml`, `php8.3-curl`
- Composer dan Git
- Node.js tidak wajib di server produksi karena hasil build Vite di `public/build/` sudah disertakan di repository.

---

## Setup Lokal

1. **Clone repository**
   ```bash
   git clone <URL_REPOSITORY> smarticagro-map
   cd smarticagro-map
   ```

2. **Install dependensi PHP dan JavaScript**
   ```bash
   composer install
   pnpm install
   ```
   *(Gunakan `npm install` jika tidak memakai `pnpm`.)*

3. **Siapkan file environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Pilih mode sumber data di `.env`**

   - **Mode Demo (tanpa database PostgreSQL eksternal):**
     ```env
     SENSOR_DATA_SOURCE=demo
     ```
   - **Mode PostgreSQL (data lapangan langsung):**
     ```env
     SENSOR_DATA_SOURCE=postgres
     SENSOR_PG_HOST=127.0.0.1
     SENSOR_PG_PORT=5432
     SENSOR_PG_DATABASE=mqtt_data
     SENSOR_PG_USERNAME=mqtt_readonly
     SENSOR_PG_PASSWORD=password_anda
     SENSOR_PG_SCHEMA=public
     SENSOR_PG_TABLE=sensor_data
     ```

5. **Build aset frontend**
   ```bash
   pnpm run build
   ```
   Untuk mode pengembangan dengan hot-reload Vite, jalankan `pnpm run dev` di terminal terpisah.

6. **Jalankan server lokal**
   ```bash
   php artisan serve --port=58051
   ```
   Buka browser dan akses `http://localhost:58051`.

---

## Konfigurasi Environment

| Variabel | Default | Keterangan |
|---|---|---|
| `APP_PORT` | `58051` | Port aplikasi web Smartic Agro |
| `APP_URL` | `http://localhost:58051` | Base URL aplikasi |
| `BACKEND_PORT` | `58052` | Port cadangan untuk service backend terpisah agar tidak bentrok |
| `BACKEND_API_URL` | `http://localhost:58052` | URL service backend terpisah (jika digunakan) |
| `APP_TIMEZONE` | `Asia/Jakarta` | Timezone default aplikasi |
| `SENSOR_DATA_SOURCE` | `demo` | Sumber data: `demo` atau `postgres` |
| `SENSOR_POLL_SECONDS` | `10` | Interval polling dashboard dalam detik |
| `SENSOR_TIMEZONE` | `Asia/Jakarta` | Timezone tampilan tabel dan batas ekspor tanggal |
| `SENSOR_MAX_XLSX_ROWS` | `50000` | Batas maksimum baris untuk ekspor format `.xlsx` |
| `SENSOR_PG_HOST` | `127.0.0.1` | Host server PostgreSQL |
| `SENSOR_PG_PORT` | `5432` | Port PostgreSQL |
| `SENSOR_PG_DATABASE` | - | Nama database sensor |
| `SENSOR_PG_USERNAME` | - | Username PostgreSQL (disarankan role `SELECT` only) |
| `SENSOR_PG_PASSWORD` | - | Password database |
| `SENSOR_PG_SSLMODE` | `prefer` | Mode SSL koneksi PostgreSQL |
| `SENSOR_PG_SCHEMA` | `public` | Nama schema PostgreSQL |
| `SENSOR_PG_TABLE` | `sensor_data` | Nama tabel penyimpanan data sensor |
| `SENSOR_PG_PK` | `id` | Nama kolom primary key tabel sensor |

---

## Skema Tabel PostgreSQL

Saat `SENSOR_DATA_SOURCE=postgres` aktif, aplikasi membaca tabel yang ditentukan di `SENSOR_PG_TABLE` (default: `public.sensor_data`) dengan kolom berikut:

| Kolom | Tipe Data Umum | Keterangan |
|---|---|---|
| `id` | `bigint` / `serial` | Primary key (`record_key`) |
| `device_id` | `varchar` | ID perangkat sensor |
| `sample_id` | `integer` / `varchar` | Nomor/ID sampel pengukuran |
| `soil_temperature` | `numeric` / `double` | Suhu tanah (°C) |
| `soil_moisture` | `numeric` / `double` | Kelembapan tanah (%) |
| `soil_ec` | `numeric` / `double` | Konduktivitas listrik tanah (µS/cm) |
| `soil_ph` | `numeric` / `double` | Tingkat keasaman tanah (pH) |
| `nitrogen` | `numeric` / `double` | Kadar Nitrogen / N (mg/kg) |
| `phosphorus` | `numeric` / `double` | Kadar Fosfor / P (mg/kg) |
| `potassium` | `numeric` / `double` | Kadar Kalium / K (mg/kg) |
| `air_temperature` | `numeric` / `double` | Suhu udara (°C) |
| `air_humidity` | `numeric` / `double` | Kelembapan udara (%) |
| `altitude` | `numeric` / `double` | Ketinggian lokasi (m dpl) |
| `latitude` | `numeric` / `double` | Koordinat lintang (`-90` s.d. `90`) |
| `longitude` | `numeric` / `double` | Koordinat bujur (`-180` s.d. `180`) |
| `received_at` | `timestamptz` / `timestamp` | Waktu data masuk ke database (boleh nullable) |

Aplikasi tidak melakukan operasi `INSERT`, `UPDATE`, `DELETE`, maupun migrasi ke tabel sensor. Disarankan menggunakan user PostgreSQL khusus dengan hak akses `SELECT` saja.

---

## Deployment ke VPS (Nginx + PHP-FPM)

Konfigurasi produksi menggunakan Nginx + PHP-FPM secara native pada port `58051` (memisahkan port web ini dari backend lain di port `58052`).

### 1. Persiapan Server
Pastikan paket berikut terpasang di VPS Ubuntu:
```bash
sudo apt update
sudo apt install -y nginx git curl unzip composer php8.3-fpm php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-curl
```

### 2. Clone dan Install Dependensi
```bash
sudo mkdir -p /var/www/smarticagro
sudo chown -R $USER:$USER /var/www/smarticagro
git clone <URL_REPOSITORY> /var/www/smarticagro
cd /var/www/smarticagro

composer install --no-dev --optimize-autoloader
```

### 3. Konfigurasi `.env` Produksi
Salin `.env.example` menjadi `.env` (jika belum ada), lalu sesuaikan nilai produksi:
```bash
cp .env.example .env
php artisan key:generate
```
Pastikan pengaturan berikut sudah terisi di `.env`:
```env
APP_ENV=production
APP_DEBUG=false
APP_PORT=58051
APP_URL=http://<IP_ATAU_DOMAIN_VPS>:58051

SENSOR_DATA_SOURCE=postgres
SENSOR_PG_HOST=127.0.0.1
SENSOR_PG_PORT=5432
SENSOR_PG_DATABASE=mqtt_data
SENSOR_PG_USERNAME=<USERNAME_POSTGRES>
SENSOR_PG_PASSWORD=<PASSWORD_POSTGRES>
```
Jika diperlukan, sesuaikan `server_name` pada `deploy/nginx/smarticagro-map.conf`.

### 4. Jalankan Skrip Setup Otomatis
```bash
bash deploy/setup-vps.sh
```
Skrip ini akan:
1. Memeriksa dan mengaktifkan service `php8.3-fpm` serta mendeteksi file socket PHP-FPM.
2. Menyalin `deploy/nginx/smarticagro-map.conf` ke `/etc/nginx/sites-available/` dan mengaktifkannya di `sites-enabled/`.
3. Menguji sintaks Nginx (`nginx -t`) dan me-reload Nginx.
4. Membuka port `58051/tcp` di firewall UFW (jika UFW aktif).
5. Mengatur kepemilikan dan izin tulis untuk direktori `storage/` dan `bootstrap/cache/`.
6. Mengoptimalkan cache konfigurasi, route, dan view Laravel.
7. Menguji respons lokal ke `http://127.0.0.1:58051`.

Setelah selesai, aplikasi dapat diakses di `http://<IP_VPS>:58051`.

### 5. Update Aplikasi di VPS
Jika ada perubahan kode baru di repository:
```bash
cd /var/www/smarticagro
git pull origin main
composer install --no-dev --optimize-autoloader
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
*(Jika mengubah CSS/JS lokal sebelum push, jalankan `pnpm run build` di mesin lokal terlebih dahulu dan ikut sertakan perubahan `public/build/` dalam commit.)*

---

## Referensi API

Seluruh endpoint berada di bawah prefix `/api/v1/monitoring`, bersifat read-only (`GET`), dan memiliki rate limit default `120` permintaan/menit (khusus `/exports` dibatasi `30` permintaan/menit).

| Method | Endpoint | Parameter Query | Deskripsi |
|---|---|---|---|
| `GET` | `/api/v1/monitoring/overview` | - | Mengembalikan pembacaan sensor terbaru, `latest_record_key`, `total_records`, `total_points`, dan `data_status`. |
| `GET` | `/api/v1/monitoring/points` | `bbox` (`min_lon,min_lat,max_lon,max_lat`), `limit` (`1..1000`, default `500`), `cursor` | Mengembalikan daftar titik koordinat unik beserta metadata sampel terbaru di setiap koordinat. |
| `GET` | `/api/v1/monitoring/measurements` | `page` (`>= 1`), `per_page` (`25`, `50`, `100`), `q` (maks 100 karakter), `range` (`today`, `last7`, `all`) | Mengembalikan daftar pengukuran terpaginasi untuk tabel data mentah. |
| `GET` | `/api/v1/monitoring/measurements/{record_key}` | - | Mengembalikan detail satu rekaman pengukuran berdasarkan primary key (`record_key`). |
| `GET` | `/api/v1/monitoring/exports` | `range` (`today`, `last7`, `all`, wajib), `format` (`csv`, `xlsx`, wajib), `q` (opsional) | Mengunduh data pengukuran dalam format CSV atau XLSX. |

---

## Pengujian

Jalankan test suite PHPUnit menggunakan mode demo (`phpunit.xml` sudah dikonfigurasi untuk pengujian terisolasi):

```bash
php artisan test
```

Untuk memeriksa format kode PHP sesuai standar Laravel Pint:

```bash
./vendor/bin/pint --test
```
