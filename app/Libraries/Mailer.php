<?php

namespace App\Libraries;

use Throwable;

/**
 * Emails to customers that need a designed (HTML) layout. Sent through the SMTP settings of .env (email.*; for Gmail:
 * protocol smtp, SMTPHost smtp.gmail.com, SMTPPort 587, SMTPCrypto tls, SMTPUser = the Gmail address, SMTPPass = an app
 * password, fromEmail = the same address). The logo travels inside the email (inline attachment), so it shows even when the
 * site is not reachable from the mail client. While SMTP is not set up and the site is not in production, the email is
 * saved as an HTML file in writable/mail/ instead, so the design can be looked at.
 */
class Mailer
{
    /** False for addresses that can never receive mail (reserved test domains: example.com/net/org, .test, .invalid, .localhost), so test accounts do not cause bounces. */
    public static function deliverable(string $email): bool
    {
        $d = strtolower((string) substr(strrchr($email, '@') ?: '', 1));

        return $d !== '' && ! preg_match('/(^|\.)(example\.(com|net|org)|localhost)$|\.(test|invalid|example)$/', $d);
    }

    /**
     * "Kirim tagihan": tells the customer of a private trip that the final price is ready, with a button to the payment page.
     * The button goes to /bayar/CODE: signed out visitors must sign in first, the account that made the booking lands on it, any other
     * signed in account is told to switch (Pages::pay). Never throws; returns a sentence for the owner's panel.
     */
    public static function privateBill(string $bookingId): string
    {
        try {
            $db = db_connect();
            $b  = $db->table('bookings')->where('id', $bookingId)->get()->getRowArray();
            if (! $b || $b['kind'] !== 'private') {
                return 'Email tidak dikirim: pesanan private trip tidak ditemukan.';
            }
            if ((string) $b['email'] === '') {
                return 'Email tidak dikirim: pesanan ini tidak punya alamat email. Kabari customer lewat WhatsApp.';
            }
            $lang   = 'en'; // system emails to customers are always in English, whatever language the booking was made in
            $trips  = new Trips($db);
            $brand  = $trips->settings()['brand'];
            helper('trip');
            $prev   = site_lang();
            site_lang($lang);
            try {
                $names = array_column($trips->destinations(), $lang === 'en' ? 'nameEn' : 'name', 'id');
                $idNames = array_column($trips->destinations(), 'name', 'id');
                $dests = implode(', ', array_map(static fn ($id) => ($names[$id] ?? '') !== '' ? $names[$id] : ($idNames[$id] ?? $id), (array) json_decode($b['dest_ids'] ?: '[]', true)));
                $q     = (array) json_decode($b['quote'] ?: '{}', true);
                if (! empty($q['custom'])) {
                    // custom trip: the country, then the cities in the order of the plan
                    $cities = array_values(array_unique(array_column((array) ($q['itinerary'] ?? []), 'city')));
                    $dests  = trim((string) ($q['country'] ?? '') . ($cities ? ': ' . implode(', ', $cities) : ''));
                } elseif (! empty($q['private']) && $b['package_id']) {
                    // private trip of a package: the package, then its destinations
                    $pkg   = $trips->packages(null, (string) $b['package_id'])[0] ?? null;
                    $dests = $pkg ? (($lang === 'en' && ($pkg['titleEn'] ?? '') !== '' ? $pkg['titleEn'] : $pkg['title']) . ($dests !== '' ? ': ' . $dests : '')) : $dests;
                }
                $set   = $trips->settings();
                // the account that owns the booking (it may differ from the address the email goes to)
                $acct  = (string) ($db->table('customers')->select('email')->where('id', (int) $b['customer_id'])->get()->getRow()->email ?? $b['email']);
                $data  = [
                    'brand' => $brand, 'lang' => $lang, 'name' => $b['name'], 'code' => $b['id'], 'email' => $acct, 'dests' => $dests,
                    'days' => $q['days'] ?? null, 'pax' => (int) $b['pax'], 'start' => $b['date'] ? tanggal($b['date'], 'full') : '',
                    'total' => rupiah((int) $b['total']), 'deadline' => $b['expires_at'] ? tanggal_jam($b['expires_at']) : '',
                    'link' => base_url(($lang === 'en' ? 'en/' : '') . 'bayar/' . $b['id']),
                    'contact' => array_values(array_filter([$set['whatsapp'] ? '+' . preg_replace('/\D/', '', $set['whatsapp']) : '', $set['email']])),
                ];
                $L = static fn (string $k, array $a = []) => lang('Site.' . $k, $a, $lang);

                return self::send((string) $b['email'], $L('mailBillSubject', [$b['id'], $brand]), $brand, $lang, 'emails/private_bill', $data, $L('mailBillText', [
                    $b['name'], $b['id'], $dests, $data['total'], $data['deadline'], $data['link'], $brand]));
            } finally {
                site_lang($prev);
            }
        } catch (Throwable $e) {
            log_message('error', '[mailer] private bill {id}: {m}', ['id' => $bookingId, 'm' => $e->getMessage()]);

            return 'Email belum terkirim karena ada kesalahan (lihat log server). Kabari customer lewat WhatsApp.';
        }
    }

    /** @return string one sentence about what happened */
    private static function send(string $to, string $subject, string $brand, string $lang, string $view, array $data, string $text): string
    {
        if (! self::deliverable($to)) {
            log_message('info', '[mailer] {to} is a reserved test domain, nothing sent', ['to' => $to]);

            return 'Email tidak dikirim: ' . $to . ' memakai domain contoh/uji yang tidak bisa menerima email.';
        }
        $cfg   = config('Email');
        $ready = (string) $cfg->fromEmail !== '' && (string) $cfg->SMTPHost !== '';
        $logo  = FCPATH . 'img/logo.png';
        if (! $ready) {
            if (ENVIRONMENT === 'production') {
                log_message('warning', '[mailer] SMTP is not set up (email.* in .env), email to {to} not sent', ['to' => $to]);

                return 'Email belum terkirim: SMTP belum diatur di .env server. Kabari customer lewat WhatsApp.';
            }
            $dir = WRITEPATH . 'mail';
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $file = $dir . '/' . date('Ymd-His') . '-' . preg_replace('/[^A-Za-z0-9]/', '', $data['code'] ?? 'mail') . '.html';
            file_put_contents($file, view($view, $data + ['logo' => 'data:image/png;base64,' . base64_encode((string) file_get_contents($logo)), 'subject' => $subject]));
            log_message('info', '[mailer] SMTP not set up; email preview for {to} saved at {f}', ['to' => $to, 'f' => $file]);

            return 'Email belum terkirim: SMTP belum diatur di .env server. Pratinjau disimpan di ' . $file . '.';
        }
        $mail = service('email');
        $mail->clear(true);
        $mail->setMailType('html');
        $mail->setFrom((string) $cfg->fromEmail, (string) $cfg->fromName ?: $brand);
        $mail->setTo($to);
        $mail->setSubject($subject);
        $mail->attach($logo, 'inline'); // by path: with a mime type given CodeIgniter would treat the first argument as the file's content
        $cid = $mail->setAttachmentCID($logo);
        $mail->setMessage(view($view, $data + ['logo' => 'cid:' . $cid, 'subject' => $subject]));
        $mail->setAltMessage($text);
        if (! $mail->send(false)) {
            log_message('error', '[mailer] to {to} failed: {e}', ['to' => $to, 'e' => strip_tags($mail->printDebugger(['headers']))]);

            return 'Email belum terkirim, cek pengaturan SMTP di .env server. Kabari customer lewat WhatsApp.';
        }

        return 'Email tagihan terkirim ke ' . $to . '.';
    }
}
