<?php

namespace App\Libraries;

use Throwable;

/**
 * Tells the owner about a new private-trip request, by Telegram, email, both, or not at all (Pengaturan > Notifikasi pesanan).
 * Telegram: a bot made with @BotFather. .env TELEGRAM_BOT_TOKEN and TELEGRAM_OWNER_CHAT_ID (TELEGRAM_CHAT_ID also works; the chat the bot writes to; the owner may
 * override it in Pengaturan), optional TELEGRAM_URL for a test server. Email goes through the SMTP settings of .env (email.*).
 * Sending never makes the customer's request fail: problems are only logged.
 */
class Notify
{
    public const CHANNELS = ['off', 'telegram', 'email', 'both'];

    /** @return array{telegram: bool, email: bool} which senders are set up on the server */
    public static function ready(): array
    {
        return ['telegram' => trim((string) env('TELEGRAM_BOT_TOKEN', '')) !== '', 'email' => (string) config('Email')->fromEmail !== '' && (string) config('Email')->SMTPHost !== ''];
    }

    /** Customer phone: "0812-3456 789" / "+62 812..." -> 62812...; '' when it does not look like a phone number. */
    public static function phone(string $s): string
    {
        $d = preg_replace('/\D/', '', $s);
        if (str_starts_with($d, '0')) {
            $d = '62' . substr($d, 1);
        }

        return strlen($d) >= 9 && strlen($d) <= 15 ? $d : '';
    }

    /** Called right after a private request is saved. */
    public static function privateRequest(string $bookingId): void
    {
        try {
            $trips = new Trips();
            $set   = $trips->settings();
            if (! in_array($set['notifyChannel'], ['telegram', 'email', 'both'], true)) {
                return;
            }
            $b = db_connect()->table('bookings')->where('id', $bookingId)->get()->getRowArray();
            if ($b) {
                $pkgReq = ! empty(json_decode($b['quote'] ?: '{}', true)['private']);
                self::deliver($set, ($pkgReq ? 'Permintaan private trip baru ' : 'Permintaan custom trip baru ') . $bookingId, self::compose($trips, $b));
            }
        } catch (Throwable $e) {
            log_message('error', '[notify] private request {id}: {m}', ['id' => $bookingId, 'm' => $e->getMessage()]);
        }
    }

    /** For the "Kirim pesan uji" button: one line per channel that was tried. */
    public static function test(): array
    {
        $set = (new Trips())->settings();

        return self::deliver($set, 'Pesan uji notifikasi', "Pesan uji dari panel owner {$set['brand']}.\nKalau pesan ini sampai, notifikasi pesanan sudah benar.", true);
    }

    /** @return string[] result per channel, for the test button and the log */
    private static function deliver(array $set, string $subject, string $text, bool $verbose = false): array
    {
        $out = [];
        if ($set['notifyChannel'] === 'off' && ! $verbose) {
            return $out;
        }
        $ch = $set['notifyChannel'];
        if ($ch === 'telegram' || $ch === 'both') {
            $to = trim($set['notifyChat'] ?: (string) (env('TELEGRAM_OWNER_CHAT_ID', '') ?: env('TELEGRAM_CHAT_ID', '')));
            $out[] = $to === '' ? 'Telegram: Chat ID tujuan belum diisi.' : 'Telegram: ' . self::sendTelegram($to, $text);
        }
        if ($ch === 'email' || $ch === 'both') {
            $to = $set['notifyEmail'] ?: $set['email'];
            $out[] = $to === '' ? 'Email: alamat tujuan belum diisi.' : 'Email: ' . self::sendEmail($to, $subject, $text, $set['brand']);
        }
        if ($ch === 'off') {
            $out[] = 'Notifikasi dimatikan (pilih saluran dulu lalu simpan).';
        }
        foreach ($out as $line) {
            log_message('info', '[notify] {l}', ['l' => $line]);
        }

        return $out;
    }

    private static function sendTelegram(string $chat, string $text): string
    {
        $token = trim((string) env('TELEGRAM_BOT_TOKEN', ''));
        if ($token === '') {
            log_message('warning', '[notify] TELEGRAM_BOT_TOKEN is empty in .env, Telegram not sent');

            return 'belum dikirim, TELEGRAM_BOT_TOKEN belum diisi di .env server.';
        }
        try {
            // the token is part of the address, so the address is never logged
            $res  = \Config\Services::curlrequest([], null, null, false)->request('POST', rtrim((string) env('TELEGRAM_URL', 'https://api.telegram.org'), '/') . '/bot' . $token . '/sendMessage', [
                'form_params' => ['chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => 'true'], 'timeout' => 8, 'http_errors' => false,
            ]);
            $data = json_decode((string) $res->getBody(), true);
        } catch (Throwable $e) {
            log_message('error', '[notify] Telegram request failed: {m}', ['m' => str_replace($token, '***', $e->getMessage())]);

            return 'gagal terhubung ke Telegram.';
        }
        if (($data['ok'] ?? false) === true) {
            return 'terkirim ke chat ' . $chat . '.';
        }
        $why = (string) ($data['description'] ?? 'HTTP ' . $res->getStatusCode());
        log_message('error', '[notify] Telegram refused: {r}', ['r' => $why]);

        return 'ditolak Telegram: ' . $why . '.' . (str_contains($why, 'chat not found') ? ' (Chat ID salah, atau bot belum pernah diajak chat: buka bot di Telegram lalu tekan Start.)' : '');
    }

    private static function sendEmail(string $to, string $subject, string $text, string $brand): string
    {
        $from = (string) config('Email')->fromEmail;
        if ($from === '' || (string) config('Email')->SMTPHost === '') {
            log_message('warning', '[notify] SMTP is not set up in .env (email.*), email not sent');

            return 'belum dikirim, SMTP belum diisi di .env server.';
        }
        if (! Mailer::deliverable($to)) {
            return 'tidak dikirim: ' . $to . ' memakai domain contoh/uji.';
        }
        $mail = service('email');
        $mail->setFrom($from, (string) config('Email')->fromName ?: $brand);
        $mail->setTo($to);
        $mail->setSubject($subject);
        $mail->setMessage($text);
        if (! $mail->send(false)) {
            log_message('error', '[notify] email failed: {e}', ['e' => strip_tags($mail->printDebugger(['headers']))]);

            return 'gagal dikirim, cek pengaturan SMTP.';
        }

        return 'terkirim ke ' . $to . '.';
    }

    private static function compose(Trips $trips, array $b): string
    {
        helper('trip');
        $prev = site_lang();
        site_lang('id'); // the owner reads Indonesian whatever language the customer used
        try {
            $names = array_column($trips->destinations(), 'name', 'id');
            $dests = implode(', ', array_map(static fn ($id) => $names[$id] ?? $id, (array) json_decode($b['dest_ids'] ?: '[]', true)));
            $q     = (array) json_decode($b['quote'] ?: '{}', true);
            if (! empty($q['custom'])) {
                $dests = (string) ($q['country'] ?? '');
            }
            $pkgReq = ! empty($q['private']); // private trip of a package: same itinerary, own date and group
            $wa    = self::phone((string) $b['wa']);
            $lines = [
                $pkgReq ? 'PERMINTAAN PRIVATE TRIP BARU' : 'PERMINTAAN CUSTOM TRIP BARU', '',
                'Kode: ' . $b['id'],
                ...($pkgReq ? ['Paket: ' . preg_replace('/^Private · /u', '', (string) $b['title'])] : []),
                'Nama: ' . $b['name'],
                'WhatsApp: ' . ($wa !== '' ? '+' . $wa . ' (https://wa.me/' . $wa . ')' : $b['wa']),
                'Email: ' . ($b['email'] ?: '-'),
                'Arah: ' . ($b['direction'] === 'in' ? 'Dari luar negeri ke Indonesia' : 'Dari Indonesia ke luar negeri'),
                (! empty($q['custom']) ? 'Negara: ' : 'Destinasi: ') . $dests,
                'Lama: ' . ($q['days'] ?? '-') . ' hari · ' . (int) $b['pax'] . ' orang · ' . ($pkgReq && $b['date'] ? date_range($b['date'], (int) $q['days']) : 'mulai ' . ($b['date'] ? tanggal($b['date']) : 'tanggal menyusul')),
                ...($pkgReq && ! empty($q['surcharge']) ? ['Biaya rombongan private: ' . rupiah((int) $q['surcharge'])] : []),
                'Tiket pesawat: ' . ($b['ticket_mode'] === 'self' ? 'beli sendiri' : 'dibelikan kami'),
                'Estimasi: ' . rupiah((int) $b['total']),
            ];
            foreach ((array) ($q['itinerary'] ?? []) as $i => $d) {
                $lines[] = 'Hari ' . ($i + 1) . ': ' . $d['city'] . (! empty($d['leg']) ? ' (dari ' . $d['leg']['from'] . ', ' . Trips::hours((float) $d['leg']['hours'], 'id') . ' jam)' : '')
                    . ' · ' . ($d['spots'] ? implode(', ', array_column($d['spots'], 'name')) : 'hari bebas');
            }
            if (trim((string) $b['note']) !== '') {
                $lines[] = 'Catatan: ' . trim((string) $b['note']);
            }
            $lines[] = '';
            $lines[] = 'Hubungi customer, lalu setujui (isi harga final) atau tolak di panel: ' . base_url('owner');

            return implode("\n", $lines);
        } finally {
            site_lang($prev);
        }
    }
}
