<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * FAQ page and home FAQ, edited by the owner (tab FAQ). Starts with a recommended set that matches how the site works today:
 * ordering an open trip and a private trip, how prices are calculated (tickets bought by us or by the customer), payment, points,
 * cancelling. Answers may have several lines ("1. ..." steps); categories are fixed (open, private, price, payment, after).
 */
class Faqs extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'position'    => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'category'    => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'open'],
            'question'    => ['type' => 'VARCHAR', 'constraint' => 255],
            'answer'      => ['type' => 'TEXT'],
            'question_en' => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => ''],
            'answer_en'   => ['type' => 'TEXT', 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['category', 'position']);
        $this->forge->createTable('faqs');

        $now = date('Y-m-d H:i:s');
        foreach (self::seed() as $i => [$cat, $q, $a, $qe, $ae]) {
            $this->db->table('faqs')->insert(['position' => $i + 1, 'category' => $cat, 'question' => $q, 'answer' => $a, 'question_en' => $qe, 'answer_en' => $ae,
                'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down()
    {
        $this->forge->dropTable('faqs', true);
    }

    /** @return array<int, array{0:string,1:string,2:string,3:string,4:string}> category, question, answer, question (en), answer (en) */
    private static function seed(): array
    {
        return [
            ['open', 'Bagaimana cara memesan open trip?',
                "1. Buka Jadwal Trip dan pilih paket yang Anda mau.\n2. Pilih tanggal keberangkatan dan jumlah tiket. Pilih juga apakah tiket pesawat dibelikan kami atau Anda beli sendiri (kalau paketnya mengizinkan).\n3. Punya kode promo atau poin? Masukkan kodenya atau centang \"Pakai poin\", lalu lihat rincian harga di sebelahnya.\n4. Masuk ke akun Anda. Belum punya? Daftar dengan email (kami kirim link verifikasi) atau langsung masuk dengan Google.\n5. Isi nama dan nomor WhatsApp, lalu tekan \"Lanjut ke pembayaran\".\n6. Bayar lunas lewat Midtrans sebelum batas waktu yang tertera di halaman pesanan.\n7. Setelah lunas, isi data peserta (sesuai paspor) di halaman pesanan. Tiket PDF tiap peserta ada di menu Akun > Tiket saya.",
                'How do I book an open trip?',
                "1. Open the trip schedule and choose a package.\n2. Pick a departure date and the number of tickets. Also choose whether we buy the flight tickets or you buy them yourself (when the package allows it).\n3. Have a promo code or points? Enter the code or tick \"Use points\" and check the price breakdown next to it.\n4. Sign in. No account yet? Sign up with your email (we send a verification link) or sign in with Google.\n5. Fill in your name and WhatsApp number, then press \"Continue to payment\".\n6. Pay in full through Midtrans before the deadline shown on the booking page.\n7. Once paid, fill in the traveller details (as in the passport) on the booking page. Each traveller's PDF ticket is under Account > My tickets."],
            ['open', 'Apakah saya wajib punya akun untuk memesan?',
                'Melihat trip, jadwal, dan harga tidak perlu akun. Untuk memesan, membayar, mengisi data peserta, dan menulis ulasan, Anda perlu akun supaya pesanan Anda aman dan bisa dilihat kapan saja di menu Akun.',
                'Do I need an account to book?',
                'Browsing trips, schedules and prices needs no account. To book, pay, fill in traveller details and write a review you need an account, so your booking stays safe and you can see it any time under Account.'],
            ['open', 'Tanggal yang saya mau sudah penuh. Apa yang bisa dilakukan?',
                'Di halaman paket, tekan "Masuk daftar tunggu" lalu isi tanggal dan jumlah orang. Kalau ada kursi yang kembali, tim kami menghubungi Anda lewat WhatsApp. Anda juga bisa memilih tanggal lain yang masih tersedia.',
                'The date I want is full. What can I do?',
                'On the package page press "Join the waiting list" and fill in the date and number of people. If seats become free again, our team contacts you on WhatsApp. You can also pick another date that is still open.'],
            ['private', 'Bagaimana cara memesan private trip?',
                "1. Buka menu Private Trip, lalu pilih arah perjalanan.\n2. Pilih destinasi yang ingin dikunjungi. Jumlah destinasi dibatasi per hari trip.\n3. Atur lama trip, jumlah orang, tanggal mulai (boleh dikosongkan), dan apakah tiket pesawat dibelikan kami.\n4. Lihat estimasi harga di kolom Ringkasan, lalu kirim permintaan (perlu masuk ke akun).\n5. Tim kami menghubungi Anda untuk memastikan jadwal dan menetapkan harga final.\n6. Setelah harga final dikirim, Anda mendapat tagihan di halaman pesanan dan membayar lewat tombol Bayar.",
                'How do I book a private trip?',
                "1. Open Private Trip and choose the direction of travel.\n2. Select the destinations you want to visit. The number of destinations is limited per trip day.\n3. Set the trip length, the number of people, a start date (optional) and whether we buy the flight tickets.\n4. Check the estimate in the Summary box, then send your request (you need to be signed in).\n5. Our team contacts you to confirm the schedule and sets the final price.\n6. Once the final price is sent you get a bill on the booking page and pay with the Pay button."],
            ['private', 'Apakah harga private trip sudah final?',
                'Belum. Harga yang tampil saat Anda menyusun trip adalah estimasi. Harga final ditetapkan tim kami setelah mengonfirmasi jadwal dan kebutuhan Anda. Anda tidak membayar apa pun sebelum harga final dikirim, dan permintaan yang belum dibayar bisa Anda batalkan sendiri.',
                'Is the private trip price final?',
                'Not yet. The price shown while you build the trip is an estimate. Our team sets the final price after confirming your schedule and needs. You pay nothing before the final price is sent, and a request that is not paid yet can be cancelled by you.'],
            ['private', 'Berapa minimal orang dan berapa destinasi yang boleh dipilih?',
                'Jumlah minimal orang tertera di kolom "Jumlah orang" pada halaman Private Trip. Batas destinasi per hari trip (kalau diterapkan) tertulis di bawah judul Ringkasan, misalnya 2 destinasi per hari. Kalau Anda memperpendek lama trip, jumlah destinasi yang boleh dipilih ikut berkurang.',
                'What is the minimum group size and how many destinations can I pick?',
                'The minimum number of people is shown at "Number of people" on the Private Trip page. The limit of destinations per trip day (when applied) is written under the Summary heading, for example 2 destinations per day. If you shorten the trip, the number of destinations you may pick goes down too.'],
            ['price', 'Bagaimana harga open trip dihitung?',
                "Harga per orang = harga darat + harga tiket pesawat. Total = harga per orang x jumlah tiket, dikurangi potongan promo dan potongan poin kalau ada.\nHarga darat meliputi akomodasi, transportasi lokal, dan kegiatan sesuai paket. Harga tiket pesawat berbeda untuk tiap tanggal keberangkatan, jadi total ikut berubah saat Anda mengganti tanggal.\nContoh ilustrasi: darat Rp 10.000.000 + tiket Rp 5.000.000 = Rp 15.000.000 per orang. Untuk 2 orang menjadi Rp 30.000.000; dengan promo 10% (potongan Rp 3.000.000) total Rp 27.000.000.",
                'How is the open trip price calculated?',
                "Price per person = land price + flight ticket price. Total = price per person x number of tickets, minus promo and points discounts if any.\nThe land price covers accommodation, local transport and activities as listed in the package. The flight ticket price differs for each departure date, so the total changes when you change the date.\nIllustration: land Rp 10,000,000 + ticket Rp 5,000,000 = Rp 15,000,000 per person. For 2 people that is Rp 30,000,000; with a 10% promo (discount Rp 3,000,000) the total is Rp 27,000,000."],
            ['price', 'Apa bedanya tiket pesawat dibelikan kami dan beli sendiri?',
                "Dibelikan kami (default): harga sudah termasuk tiket pesawat pulang pergi untuk rombongan. Anda terbang bersama rombongan, dan jadwal penerbangan tampil di halaman pesanan setelah kami membeli tiket.\nBeli sendiri (hanya di paket yang mengizinkan): Anda hanya membayar harga darat, jadi total lebih murah. Anda membeli tiket sendiri dan harus tiba di titik kumpul sesuai jadwal di halaman paket. Pilihan ini ada di bagian \"Tiket pesawat\" saat memesan.",
                'What is the difference between tickets bought by us and tickets you buy yourself?',
                "Bought by us (default): the price includes the return flight for the group. You fly with the group, and the flight schedule appears on your booking page once we have bought the tickets.\nYou buy yourself (only on packages that allow it): you pay the land price only, so the total is lower. You buy your own ticket and must arrive at the meeting point on time, as shown on the package page. This option is under \"Flight ticket\" when you book."],
            ['price', 'Bagaimana estimasi harga private trip dihitung?',
                "Harga darat per orang = jumlah harga private semua destinasi yang Anda pilih. Estimasi tiket per orang = jumlah estimasi tiket destinasi itu.\nEstimasi total = (harga darat + estimasi tiket) x jumlah orang. Kalau Anda memilih beli tiket sendiri, bagian tiket tidak dihitung.\nAngka ini hanya estimasi. Harga final ditetapkan tim kami setelah konfirmasi.",
                'How is the private trip estimate calculated?',
                "Land price per person = the sum of the private prices of all destinations you pick. Estimated ticket per person = the sum of those destinations' ticket estimates.\nEstimated total = (land price + estimated ticket) x number of people. If you choose to buy your own tickets, the ticket part is left out.\nThese figures are only an estimate. Our team sets the final price after confirming."],
            ['price', 'Bagaimana cara kerja poin?',
                'Setiap pesanan yang sudah lunas memberi poin sebesar 1% dari total yang dibayar (1 poin = Rp 1). Poin bisa dipakai sebagai potongan di pesanan open trip berikutnya, maksimal 50% dari total pesanan. Saldo dan riwayat poin ada di menu Akun > Poin. Kalau pesanan yang memakai poin dibatalkan atau kedaluwarsa, poinnya kembali.',
                'How do points work?',
                'Every paid booking earns points worth 1% of the amount paid (1 point = Rp 1). Points can be used as a discount on your next open trip booking, up to 50% of the order total. Your balance and history are under Account > Points. If a booking that used points is cancelled or expires, the points come back.'],
            ['payment', 'Bagaimana cara membayar?',
                'Pembayaran lewat Midtrans: transfer bank (virtual account), e-wallet, dan metode lain yang tersedia. Pembayaran dilakukan lunas, tidak ada uang muka. Tekan tombol Bayar di halaman pesanan, pilih metode, lalu ikuti petunjuknya. Status pesanan berubah menjadi Lunas otomatis setelah pembayaran diterima.',
                'How do I pay?',
                'Payment is through Midtrans: bank transfer (virtual account), e-wallets and other available methods. Payment is in full, with no down payment. Press the Pay button on the booking page, choose a method and follow the steps. The booking turns to Paid automatically once the payment is received.'],
            ['payment', 'Berapa lama batas waktu pembayaran?',
                'Batas waktunya tertera di halaman pesanan (tanggal dan jam). Selama menunggu pembayaran, kursi Anda ditahan. Kalau lewat batas waktu, pesanan kedaluwarsa otomatis dan kursi dilepas untuk orang lain. Anda bisa memesan lagi selama kursi masih ada.',
                'How long do I have to pay?',
                'The deadline is shown on the booking page (date and time). While you are paying, your seats are held. After the deadline the booking expires automatically and the seats are released to others. You can book again as long as seats are available.'],
            ['payment', 'Bagaimana kalau saya ingin membatalkan pesanan?',
                'Pesanan yang belum dibayar bisa Anda batalkan sendiri lewat tombol "Batalkan pesanan" di halaman pesanan, dan kursi langsung kembali. Pesanan yang sudah lunas dibatalkan oleh tim kami: hubungi kami lewat WhatsApp dengan kode pesanan Anda. Ketentuan pengembalian dana dijelaskan oleh tim kami saat Anda menghubungi.',
                'What if I want to cancel my booking?',
                'A booking that is not paid yet can be cancelled by you with the "Cancel booking" button on the booking page, and the seats are released at once. A paid booking is cancelled by our team: contact us on WhatsApp with your booking code. Our team explains the refund terms when you get in touch.'],
            ['after', 'Apa yang perlu disiapkan setelah membayar?',
                "1. Isi data peserta di halaman pesanan: nama sesuai paspor, nomor paspor, masa berlaku paspor, dan tanggal lahir. Peserta yang sering ikut bisa disimpan di Akun > Data traveler supaya berikutnya tinggal dipilih.\n2. Pastikan paspor berlaku minimal 6 bulan setelah tanggal berangkat.\n3. Cek persyaratan visa di bagian \"Titik kumpul dan persyaratan\" di halaman paket.\n4. Unduh tiket PDF tiap peserta di Akun > Tiket saya, dan datang ke titik kumpul sesuai jadwal.",
                'What should I prepare after paying?',
                "1. Fill in the traveller details on the booking page: name as in the passport, passport number, passport expiry and date of birth. People who often travel with you can be saved under Account > Saved travellers so you just pick them next time.\n2. Make sure the passport is valid for at least 6 months after the departure date.\n3. Check the visa requirements under \"Meeting point and requirements\" on the package page.\n4. Download each traveller's PDF ticket under Account > My tickets and come to the meeting point on time."],
            ['after', 'Bagaimana cara melihat status pesanan?',
                'Masuk ke akun Anda lalu buka menu Akun, atau buka halaman Cek Pesanan. Di sana semua pesanan dikelompokkan menjadi belum dibayar, sudah dibayar, dan dibatalkan atau kedaluwarsa. Anda juga bisa mencari lewat kode pesanan yang diawali JA.',
                'How do I check the status of my booking?',
                'Sign in and open Account, or open the My Booking page. All your bookings are grouped as unpaid, paid, and cancelled or expired. You can also look one up by its booking code, which starts with JA.'],
            ['after', 'Apakah bisa untuk turis dari luar negeri?',
                'Bisa. Pilih arah "Dari luar negeri ke Indonesia" untuk paket yang berangkat dari luar negeri menuju destinasi di Indonesia, baik di Jadwal Trip maupun di Private Trip.',
                'Can foreign tourists book too?',
                'Yes. Choose the direction "From abroad to Indonesia" for packages that depart from abroad to destinations in Indonesia, both in the trip schedule and in Private Trip.'],
        ];
    }
}
