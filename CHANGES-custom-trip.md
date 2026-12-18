# Custom trip, daftar perubahan

Isi zip ini mengikuti struktur folder repo open-trip. Salin ke root repo dan timpa file yang sama.
Dasarnya commit "First Commit" (d3d80bb). Kalau repo kamu sudah berubah sejak itu, lebih aman pakai custom-trip.patch dengan `git am custom-trip.patch`.

## File baru

app/Libraries/CustomTrip.php : mesin aturan custom trip (cek rencana, harga, snapshot itinerary)
app/Database/Migrations/2026-12-18-000001_CustomTrip.php : tabel ct_countries, ct_regions, ct_cities, ct_spots, ct_legs, kolom bookings.owner_note
app/Database/Migrations/2026-12-18-000002_CustomTripFaqs.php : memperbarui 5 FAQ bawaan (FAQ yang sudah diedit owner tidak disentuh)
app/Database/Seeds/CustomTripSeeder.php : memuat data contoh
app/Database/Seeds/custom-trip-data.json : contoh China (4 wilayah, 11 kota) dan Korea (3 wilayah, 5 kota)
app/Views/pages/custom.php : halaman /custom-trip
public/js/customtrip.js : mesin aturan versi JS (sama persis dengan versi PHP)
tests/_support/fixtures/custom-trip-cases.json : kasus uji bersama PHP dan JS
tests/js/customtrip.test.mjs : tes JS
tests/unit/CustomTripTest.php : tes PHPUnit

## File berubah

README.md
app/Config/Routes.php : route /custom-trip, /private diarahkan 301 ke /custom-trip, API owner baru
app/Controllers/Api/Owner.php : tolak booking, simpan/hapus negara custom, muat contoh
app/Controllers/Pages.php
app/Helpers/trip_helper.php
app/Language/en/Site.php
app/Language/id/Site.php
app/Libraries/Mailer.php
app/Libraries/Notify.php
app/Libraries/Payments.php
app/Libraries/Trips.php
app/Views/layout.php
app/Views/pages/booking.php : itinerary per hari dan alasan penolakan
app/Views/pages/country.php
app/Views/pages/dests.php
app/Views/pages/home.php
app/Views/pages/trips.php
public/css/site.css
public/js/app.js : builder custom trip per hari
public/js/owner.js : menu Custom trip di Katalog, tombol Setujui dan Tolak
public/js/store.js

## File yang dihapus

app/Views/pages/private.php (diganti custom.php). Hapus manual dari repo kamu.

## Database

php spark migrate
php spark db:seed CustomTripSeeder

## Cara mencoba

php spark serve, lalu buka http://localhost:8080/custom-trip
Pilih negara, susun hari per hari, kirim permintaan. Status booking menjadi "Menunggu persetujuan".
Masuk panel owner (/owner), buka Booking, lalu Setujui dan kirim tagihan atau Tolak dengan alasan.
Pembayaran Midtrans baru terbuka setelah disetujui.
Aturan dan data negara bisa diubah di panel owner, Katalog, Custom trip.

## Tes

vendor/bin/phpunit tests/unit/CustomTripTest.php
node tests/js/customtrip.test.mjs

## Belum dicek

Tampilan di browser asli dan HP, pembayaran sandbox Midtrans, dan pengiriman email.
