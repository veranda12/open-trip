<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The default FAQ answers about the private trip builder now describe the custom trip (one country, one city per day,
 * owner approval before payment). Only rows whose question and answer are still the original defaults are changed, so an answer the
 * owner already rewrote stays as it is. down() puts the old wording back on the rows this changed.
 */
class CustomTripFaqs extends Migration
{
    public function up()
    {
        foreach (self::pairs() as [$old, $new]) {
            $this->swap($old, $new);
        }
    }

    public function down()
    {
        foreach (self::pairs() as [$old, $new]) {
            $this->swap($new, $old);
        }
    }

    private function swap(array $from, array $to): void
    {
        $this->db->table('faqs')->where('question', $from[0])->where('answer', $from[1])->update([
            'question' => $to[0], 'answer' => $to[1], 'question_en' => $to[2], 'answer_en' => $to[3], 'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return array<int, array{0: array<int, string>, 1: array<int, string>}> [old, new], each [question, answer, question (en), answer (en)] */
    private static function pairs(): array
    {
        return [
            [
                ['Bagaimana cara memesan private trip?',
                    "1. Buka menu Private Trip, lalu pilih arah perjalanan.\n2. Pilih destinasi yang ingin dikunjungi. Jumlah destinasi dibatasi per hari trip.\n3. Atur lama trip, jumlah orang, tanggal mulai (boleh dikosongkan), dan apakah tiket pesawat dibelikan kami.\n4. Lihat estimasi harga di kolom Ringkasan, lalu kirim permintaan (perlu masuk ke akun).\n5. Tim kami menghubungi Anda untuk memastikan jadwal dan menetapkan harga final.\n6. Setelah harga final dikirim, Anda mendapat tagihan di halaman pesanan dan membayar lewat tombol Bayar.",
                    'How do I book a private trip?',
                    "1. Open Private Trip and choose the direction of travel.\n2. Select the destinations you want to visit. The number of destinations is limited per trip day.\n3. Set the trip length, the number of people, a start date (optional) and whether we buy the flight tickets.\n4. Check the estimate in the Summary box, then send your request (you need to be signed in).\n5. Our team contacts you to confirm the schedule and sets the final price.\n6. Once the final price is sent you get a bill on the booking page and pay with the Pay button."],
                ['Bagaimana cara memesan custom trip?',
                    "1. Buka menu Custom Trip, pilih arah perjalanan, lalu pilih satu negara.\n2. Untuk setiap hari, pilih satu kota, lalu centang tempat wisata di kota itu.\n3. Atur jumlah orang, tanggal mulai, dan apakah tiket pesawat dibelikan kami.\n4. Lihat estimasi harga di kolom Ringkasan, lalu kirim permintaan (perlu masuk ke akun).\n5. Tim kami menghubungi Anda lewat WhatsApp untuk memastikan rute dan menetapkan harga final.\n6. Setelah permintaan disetujui, Anda mendapat tagihan di halaman pesanan dan membayar lewat tombol Bayar.",
                    'How do I book a custom trip?',
                    "1. Open Custom Trip, choose the direction of travel, then choose one country.\n2. For each day, choose one city, then tick the sights in that city.\n3. Set the number of people, the start date and whether we buy the flight tickets.\n4. Check the estimate in the Summary box, then send your request (you need to be signed in).\n5. Our team contacts you on WhatsApp to confirm the route and sets the final price.\n6. Once your request is approved you get a bill on the booking page and pay with the Pay button."],
            ],
            [
                ['Apakah harga private trip sudah final?',
                    'Belum. Harga yang tampil saat Anda menyusun trip adalah estimasi. Harga final ditetapkan tim kami setelah mengonfirmasi jadwal dan kebutuhan Anda. Anda tidak membayar apa pun sebelum harga final dikirim, dan permintaan yang belum dibayar bisa Anda batalkan sendiri.',
                    'Is the private trip price final?',
                    'Not yet. The price shown while you build the trip is an estimate. Our team sets the final price after confirming your schedule and needs. You pay nothing before the final price is sent, and a request that is not paid yet can be cancelled by you.'],
                ['Apakah harga custom trip sudah final?',
                    'Belum. Harga yang tampil saat Anda menyusun trip adalah estimasi. Harga final ditetapkan tim kami saat menyetujui permintaan Anda. Anda tidak membayar apa pun sebelum disetujui, dan permintaan yang belum dibayar bisa Anda batalkan sendiri. Kalau permintaan tidak bisa kami jalankan, alasannya tampil di halaman pesanan.',
                    'Is the custom trip price final?',
                    'Not yet. The price shown while you build the trip is an estimate. Our team sets the final price when it approves your request. You pay nothing before approval, and a request that is not paid yet can be cancelled by you. If we cannot run a request, the reason shows on the booking page.'],
            ],
            [
                ['Berapa minimal orang dan berapa destinasi yang boleh dipilih?',
                    'Jumlah minimal orang tertera di kolom "Jumlah orang" pada halaman Private Trip. Batas destinasi per hari trip (kalau diterapkan) tertulis di bawah judul Ringkasan, misalnya 2 destinasi per hari. Kalau Anda memperpendek lama trip, jumlah destinasi yang boleh dipilih ikut berkurang.',
                    'What is the minimum group size and how many destinations can I pick?',
                    'The minimum number of people is shown at "Number of people" on the Private Trip page. The limit of destinations per trip day (when applied) is written under the Summary heading, for example 2 destinations per day. If you shorten the trip, the number of destinations you may pick goes down too.'],
                ['Kenapa ada kota atau tempat wisata yang tidak bisa dipilih?',
                    "Supaya jadwal tiap hari masuk akal, setiap negara punya aturan sendiri:\n1. Satu trip hanya di satu negara, dan satu kota per hari.\n2. Kota dikelompokkan per wilayah. Satu trip di satu wilayah, trip yang cukup panjang boleh dua wilayah.\n3. Kota berikutnya harus punya rute dari kota sebelumnya. Perjalanan yang jauh menjadi hari perjalanan dengan sedikit tempat wisata.\n4. Setiap hari ada batas jam dan jumlah tempat wisata.\n5. Hari pertama dan terakhir di kota yang punya bandara internasional.\nAlasan sebuah pilihan dikunci tertulis di sebelahnya. Aturan lengkap negara itu tampil di kolom kiri halaman Custom Trip.",
                    'Why can I not pick some cities or sights?',
                    "Each country has its own rules so that every day stays realistic:\n1. One country per trip and one city per day.\n2. Cities are grouped into regions. A trip stays in one region, longer trips may cover two.\n3. The next city needs a route from the city before it. A long journey becomes a travel day with few sights.\n4. Every day has a limit of hours and sights.\n5. The first and last day are in a city with an international airport.\nThe reason a choice is locked is written next to it. The full rules of that country are in the left column of the Custom Trip page."],
            ],
            [
                ['Bagaimana estimasi harga private trip dihitung?',
                    "Harga darat per orang = jumlah harga private semua destinasi yang Anda pilih. Estimasi tiket per orang = jumlah estimasi tiket destinasi itu.\nEstimasi total = (harga darat + estimasi tiket) x jumlah orang. Kalau Anda memilih beli tiket sendiri, bagian tiket tidak dihitung.\nAngka ini hanya estimasi. Harga final ditetapkan tim kami setelah konfirmasi.",
                    'How is the private trip estimate calculated?',
                    "Land price per person = the sum of the private prices of all destinations you pick. Estimated ticket per person = the sum of those destinations' ticket estimates.\nEstimated total = (land price + estimated ticket) x number of people. If you choose to buy your own tickets, the ticket part is left out.\nThese figures are only an estimate. Our team sets the final price after confirming."],
                ['Bagaimana estimasi harga custom trip dihitung?',
                    "Harga darat per orang = harga per hari kota yang Anda pilih (hotel, pemandu, kendaraan) + tiket tempat wisata + perjalanan antar kota.\nEstimasi total = (harga darat + estimasi tiket pesawat pulang pergi) x jumlah orang. Kalau Anda memilih beli tiket sendiri, bagian tiket pesawat tidak dihitung.\nAngka ini hanya estimasi. Harga final ditetapkan tim kami saat menyetujui permintaan.",
                    'How is the custom trip estimate calculated?',
                    "Land price per person = the daily price of the cities you pick (hotel, guide, car) + sight tickets + travel between cities.\nEstimated total = (land price + estimated return flight) x number of people. If you choose to buy your own tickets, the flight part is left out.\nThese figures are only an estimate. Our team sets the final price when it approves the request."],
            ],
            [
                ['Apakah bisa untuk turis dari luar negeri?',
                    'Bisa. Pilih arah "Dari luar negeri ke Indonesia" untuk paket yang berangkat dari luar negeri menuju destinasi di Indonesia, baik di Jadwal Trip maupun di Private Trip.',
                    'Can foreign tourists book too?',
                    'Yes. Choose the direction "From abroad to Indonesia" for packages that depart from abroad to destinations in Indonesia, both in the trip schedule and in Private Trip.'],
                ['Apakah bisa untuk turis dari luar negeri?',
                    'Bisa. Pilih arah "Dari luar negeri ke Indonesia" untuk paket yang berangkat dari luar negeri menuju destinasi di Indonesia, baik di Jadwal Trip maupun di Custom Trip.',
                    'Can foreign tourists book too?',
                    'Yes. Choose the direction "From abroad to Indonesia" for packages that depart from abroad to destinations in Indonesia, both in the trip schedule and in Custom Trip.'],
            ],
        ];
    }
}
