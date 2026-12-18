# Jelajah Awan, CodeIgniter 4 + MySQL

Versi server dari situs open trip. Tampilan (HTML, CSS, animasi intro) sama persis dengan `../site/`. Halaman publik dirender oleh CodeIgniter dengan URL asli (`/trip/jepang-musim-semi`) supaya bisa diindeks Google; data di MySQL.

## Kebutuhan

- PHP 8.2 atau lebih baru dengan ekstensi `intl`, `mbstring`, `mysqli`, `fileinfo`. (PHP bawaan XAMPP 8.0 terlalu lama untuk CI 4.7.)
- MySQL 8 atau MariaDB 10.4+.
- Composer.

## Menjalankan

```
composer install
cp env .env              # lalu isi bagian database.default.* dan app.baseURL
php spark migrate
php spark db:seed DemoSeeder                 # data contoh (termasuk custom trip China dan Korea)
php spark owner:set owner@domain.com         # buat akun owner, password diminta (min. 10 karakter)
php spark serve                              # http://localhost:8080
```

Panel owner ada di `/owner` dan wajib login. Versi bahasa Inggris situs ada di `/en`.

Database yang sudah berjalan: `php spark migrate` membuat tabel custom trip dan memperbarui jawaban FAQ bawaan tentang private trip (jawaban yang sudah diubah owner tidak disentuh). Contoh China dan Korea bisa dimuat tanpa menghapus pesanan lewat `php spark db:seed CustomTripSeeder` atau tombol "Muat contoh China dan Korea" di panel owner, menu Custom trip.

## Custom trip

Trip susunan sendiri, di `/custom-trip`. Customer memilih satu negara, lalu satu kota per hari dan tempat wisata di kota itu. Owner mengatur semuanya per negara di panel owner, menu Custom trip: wilayah, kota (harga per hari, bandara internasional), tempat wisata (lama kunjungan, harga tiket), waktu tempuh antar kota, dan angka aturan.

Aturan yang dicek saat customer menyusun trip dan dicek ulang di server:

- Satu negara per trip, satu kota per hari, tempat wisata hanya dari kota hari itu.
- Satu wilayah per trip; trip mulai N hari (diatur owner, contoh 7) boleh dua wilayah. Memilih kota di wilayah lain memindahkan hari lain ke kota itu.
- Kota berikutnya harus punya rute dari kota sebelumnya. Rute di atas batas jam (contoh 4 jam) menjadi hari perjalanan dengan sedikit tempat wisata, atau tidak boleh sama sekali (pilihan owner).
- Batas jam per hari (tempat wisata + waktu pindah kota, contoh 8 jam) dan batas jumlah tempat wisata per hari (contoh 4).
- Hari pertama dan terakhir di kota dengan bandara internasional.
- Lama trip minimal dan maksimal, jumlah orang minimal, dan tanggal mulai paling cepat N hari dari hari ini (contoh 30).

Estimasi per orang = harga per hari tiap kota + tiket tempat wisata + perjalanan antar kota, ditambah perkiraan tiket pesawat pulang pergi kalau dibelikan kami. Permintaan masuk ke Pesanan dengan status "Menunggu persetujuan". Owner menyetujui dengan mengisi harga final (customer lalu bisa membayar lewat Midtrans dan menerima email tagihan) atau menolak dengan alasan yang tampil di halaman pesanan customer.

Aturan ada di dua tempat yang harus sama: `public/js/customtrip.js` (browser) dan `app/Libraries/CustomTrip.php` (server). Keduanya dites dengan kasus yang sama di `tests/_support/fixtures/custom-trip-cases.json`:

```
vendor/bin/phpunit
node --test tests/js/customtrip.test.mjs
```

## Private trip dari paket

Halaman `/private-trip` (`/private` dialihkan ke sana) berisi paket yang dibuka owner untuk private trip. Customer memilih tanggal sendiri dan jumlah orang di halaman paket (tab Private trip), lalu ketersediaan dicek langsung. Permintaan masuk ke Pesanan sebagai "Menunggu persetujuan"; owner mengecek kesiapan tim, mengisi harga final (customer menerima tagihan dan membayar lewat Midtrans) atau menolak dengan alasan.

Owner mengatur per paket di panel owner, menu Katalog, Private trip: aktif atau tidak, jumlah orang minimal dan maksimal, harga per orang (dan harga coret), biaya tambahan rombongan, tanggal mulai paling cepat N hari dari hari ini, jumlah rombongan private yang bisa jalan bersamaan (0 berarti tanpa batas), dan tanggal tutup. Tanggal dianggap penuh kalau rombongan yang sudah disetujui atau lunas di paket itu sudah mencapai batas; saat owner menyetujui, ketersediaan dicek ulang.

Aturan ada di `public/js/privatetrip.js` dan `app/Libraries/PrivateTrip.php`, dites dengan kasus yang sama di `tests/_support/fixtures/private-trip-cases.json` (`node --test tests/js/privatetrip.test.mjs`). Contoh pengaturan untuk lima paket contoh: `php spark db:seed PrivateTripSeeder` (hanya paket yang belum punya pengaturan private).

## Data master negara dan kota

Panel owner, menu Master custom trip, berisi tabel negara, wilayah, kota, tempat wisata, rute, dan aturan. Saat menambah negara, wilayah, atau kota, owner bisa memilih dari daftar dunia gratis, dan tombol Impor kota mengambil banyak kota sekaligus. Daftar itu diisi sekali ke database lokal, jadi situs tidak memanggil layanan luar saat dipakai:

```
php spark migrate
php spark geo:import            # kota berpenduduk 15.000 ke atas, unduhan sekitar 3 MB
php spark geo:import --min 5000  # lebih banyak kota (pilihan: 15000, 5000, 1000, 500)
```

Sumber data: negara, wilayah, dan kota dari [GeoNames](https://www.geonames.org/) (lisensi CC BY 4.0, cantumkan kredit), kode bandara dari [OurAirports](https://ourairports.com/data/) (domain publik). Kredit tampil di panel owner. Tanpa koneksi internet, unduh `countryInfo.txt`, `admin1CodesASCII.txt`, `cities15000.zip`, dan `airports.csv` ke satu folder lalu jalankan `php spark geo:import --dir folder`. Nama negara dalam bahasa Indonesia diambil dari ekstensi PHP intl kalau terpasang.

API owner (perlu login owner): `GET api/owner/geo?q=`, `GET api/owner/geo/{ISO2}/regions`, `GET api/owner/geo/{ISO2}/cities?q=&region=&limit=&offset=`.

Pasang cron untuk melepas kursi pesanan yang lewat batas bayar (contoh tiap 15 menit):

```
*/15 * * * * cd /path/ci4 && php spark bookings:expire
*/15 * * * * cd /path/ci4 && php spark flights:status
```

Akses lewat tunnel (ngrok): jalankan ngrok ke port 8080 lalu isi `app.tunnelHosts = <host-ngrok>` di `.env` (boleh beberapa, pisah koma). Request ke host itu memakai `https://<host>/` sebagai base URL; localhost tidak berubah.

Pembayaran open trip lewat Midtrans Snap: isi `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, dan `MIDTRANS_PRODUCTION = false` (sandbox) di `.env`, lalu `php spark migrate`. Izin server key: Snap Checkout = Write, Core API = Read. Masukkan IP publik server ke Settings → IP Whitelist di dashboard Midtrans; tanpa itu semua request dijawab 401. Setelah deploy, isi Notification URL di dashboard Midtrans dengan `https://<domain>/api/midtrans/notify`. PHP harus punya CA bundle (`curl.cainfo` dan `openssl.cafile` di php.ini); kalau belum, request HTTPS ke Midtrans dan AirLabs gagal dengan error "unable to get local issuer certificate". Detail: `docs/tasks/midtrans.md`.

Jadwal dan status penerbangan rombongan diambil dari AirLabs. Isi `AIRLABS_KEY = ...` di `.env`. Batas harian bawaannya 30 request, dan cek status berhenti di 25 supaya sisanya tetap bisa dipakai untuk mengambil jadwal. Keduanya bisa diubah lewat `AIRLABS_DAILY_LIMIT` dan `AIRLABS_STATUS_LIMIT`. Owner cukup mengisi nomor penerbangan di jadwal keberangkatan. Jadwal diambil saat paket disimpan, dan `flights:status` mengecek status mulai 9 jam sebelum berangkat.

Customer harus login untuk memesan, mengirim permintaan custom trip, membayar, mengisi data peserta, dan menulis ulasan. Melihat trip, jadwal, destinasi, dan cek pesanan tidak perlu login. Halaman akun ada di `/masuk`, `/daftar`, `/lupa-password`, dan `/akun`. Link reset password dikirim lewat email, jadi isi bagian email di `.env`:

```
email.protocol   = smtp
email.fromEmail  = noreply@domain.com
email.fromName   = Jelajah Awan
email.SMTPHost   = smtp.domain.com
email.SMTPUser   = ...
email.SMTPPass   = ...
email.SMTPPort   = 587
email.SMTPCrypto = tls
```

Selama bukan `production`, link reset juga ditulis ke `writable/logs` supaya bisa diuji tanpa SMTP.

Link lama berbentuk `/#/trip/...` otomatis dialihkan ke URL baru.

Untuk produksi: **isi `app.baseURL` dengan domain asli** (dipakai untuk `<base href>`, canonical, sitemap, dan og:image), arahkan document root web server ke folder `public/`, set `CI_ENVIRONMENT = production`, pakai HTTPS dan set `cookie.secure = true` (cookie sesi login hanya dikirim lewat HTTPS), dan pastikan `writable/` serta `public/uploads/` bisa ditulis oleh PHP.

## Isi penting

- `app/Libraries/Trips.php` semua baca/tulis data, aturan harga, pemesanan (kuota dikunci dengan `SELECT ... FOR UPDATE`).
- `app/Controllers/Pages.php` halaman publik (beranda, `/trip`, `/trip/{id}`, `/destinasi`, `/custom-trip`, `/cek-pesanan`, `/pesanan/{kode}`, `/owner`), `sitemap.xml`, `robots.txt`, 404.
- `app/Views/layout.php` kerangka halaman + meta SEO (title, description, canonical, Open Graph, JSON-LD `TouristTrip`). `app/Views/pages/` isi tiap halaman. `app/Helpers/trip_helper.php` format rupiah/tanggal/kartu, setara dengan versi JS.
- `public/js/app.js` hanya bagian interaktif: intro (sekali per kunjungan), widget pesan, penyusun custom trip, modal, toast, panel owner.
- `app/Controllers/Api/Site.php` API publik: `GET api/data`, `POST api/bookings`, `GET api/bookings/{kode}`.
- `app/Controllers/Api/Owner.php` API owner (login, paket, destinasi, status pesanan, pengaturan, reset, upload foto). Dijaga filter `app/Filters/OwnerAuth.php`.
- `app/Database/Migrations/` skema tabel, `app/Database/Seeds/` data contoh (`demo-data.json`).
- `public/js/store.js` lapisan data di browser, sekarang memanggil API. `public/uploads/` foto yang diunggah owner.

## Aturan harga

Sama seperti `../README.md`. Total selalu dihitung ulang di server; angka dari browser tidak dipakai.
