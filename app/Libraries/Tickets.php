<?php

namespace App\Libraries;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * E-tickets: one PDF per traveller of a paid booking, with a QR code that opens /tiket/cek/<token> (a public page that says
 * whether the ticket is valid, with the traveller's first name only). The token is booking code, traveller number and a
 * short HMAC, so a ticket cannot be made up for a booking that does not exist. Secret: .env TICKET_SECRET, or a random key
 * that is created once in writable/ticket.key.
 */
class Tickets
{
    private Trips $trips;

    public function __construct(?Trips $trips = null)
    {
        $this->trips = $trips ?? new Trips();
    }

    private static function secret(): string
    {
        $env = trim((string) env('TICKET_SECRET', ''));
        if ($env !== '') {
            return $env;
        }
        $file = WRITEPATH . 'ticket.key';
        if (! is_file($file)) {
            file_put_contents($file, bin2hex(random_bytes(32)), LOCK_EX);
        }

        return trim((string) file_get_contents($file));
    }

    public static function token(string $code, int $n): string
    {
        return $code . '-' . $n . '-' . substr(hash_hmac('sha256', $code . '|' . $n, self::secret()), 0, 12);
    }

    /** [code, n] of a valid token, else null. */
    public static function parse(string $token): ?array
    {
        if (! preg_match('/^([A-Z0-9]{4,20})-(\d{1,3})-([0-9a-f]{12})$/', $token, $m) || ! hash_equals(substr(hash_hmac('sha256', $m[1] . '|' . $m[2], self::secret()), 0, 12), $m[3])) {
            return null;
        }

        return [$m[1], (int) $m[2]];
    }

    /** Paid bookings of an account that have tickets, newest trip first. Each has its travellers (with full data for the PDF only). */
    public function forCustomer(int $customerId): array
    {
        $out = [];
        foreach (db_connect()->table('bookings')->where(['customer_id' => $customerId, 'status' => 'lunas'])->orderBy('date', 'DESC')->get()->getResultArray() as $r) {
            $b = $this->trips->publicBooking($r['id'], $customerId);
            if ($b) {
                $out[] = $b;
            }
        }

        return $out;
    }

    /** Facts a ticket page shows for traveller $n of a booking, or null when there is no such paid ticket. */
    public function check(string $code, int $n): ?array
    {
        $b = $this->trips->publicBooking($code);
        $p = $b['participants'][$n - 1] ?? null;
        if (! $b || $b['status'] !== 'lunas' || ! $p) {
            return null;
        }
        $parts = preg_split('/\s+/', trim($p['name']));

        return ['code' => $b['id'], 'n' => $n, 'of' => count($b['participants']), 'title' => $b['kind'] === 'private' ? '' : $b['title'], 'kind' => $b['kind'], 'date' => $b['date'],
            'days' => $b['days'], 'who' => count($parts) > 1 ? $parts[0] . ' ' . mb_substr(end($parts), 0, 1) . '.' : $parts[0]];
    }

    private static function qrPng(string $text): string
    {
        return (new QRCode(new QROptions(['outputInterface' => QRGdImagePNG::class, 'outputBase64' => true, 'eccLevel' => EccLevel::M, 'scale' => 6, 'quietzoneSize' => 1])))->render($text);
    }

    /** PDF bytes of ticket $n (1-based) of the booking, or null when it does not exist for a paid booking of this account. */
    public function pdf(string $code, int $n, int $customerId, string $lang): ?string
    {
        $b = $this->trips->publicBooking($code, $customerId);
        $p = $b['participants'][$n - 1] ?? null;
        if (! $b || ! $b['mine'] || $b['status'] !== 'lunas' || ! $p) {
            return null;
        }
        // full passport for the holder's own ticket, masked everywhere else
        $full = db_connect()->table('participants')->where(['booking_id' => $b['id'], 'position' => $n - 1])->get()->getRowArray();
        $pkg  = $b['packageId'] ? ($this->trips->packages(true, $b['packageId'])[0] ?? null) : null;
        $meet = $pkg ? ($lang === 'en' && $pkg['meetingPointEn'] ? $pkg['meetingPointEn'] : $pkg['meetingPoint']) : '';
        $url  = base_url('tiket/cek/' . self::token($b['id'], $n));
        $h    = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $L    = static fn ($k, $a = []) => lang('Site.' . $k, $a, $lang);

        $end    = $b['date'] && $b['days'] ? date('Y-m-d', strtotime($b['date'] . ' +' . max(0, $b['days'] - 1) . ' days')) : null;
        $when   = $b['date'] ? ($end && $end !== $b['date'] ? tanggal($b['date']) . ' – ' . tanggal($end) : tanggal($b['date'])) : $L('dateTbd');
        $flight = '';
        foreach (['go', 'back'] as $leg) {
            $f = $b['flights'][$leg] ?? null;
            if ($f) {
                $flight .= '<tr><td class="k">' . $h($L('flightLeg')[$leg]) . '</td><td>' . $h($f['no']) . ' · ' . $h($f['from']) . ' → ' . $h($f['to']) . ' · ' . $h(tanggal($f['date'])) . ($f['dep'] ? ' ' . $h(substr($f['dep'], 11, 5)) : '') . '</td></tr>';
            }
        }
        $row = static fn ($k, $v) => $v === '' ? '' : '<tr><td class="k">' . $k . '</td><td>' . $v . '</td></tr>';
        $html = '<html><head><meta charset="utf-8"><style>
            @page { margin: 28px; } body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0b2233; }
            .top { background: #0b2233; color: #fff; padding: 16px 20px; } .top img { height: 30px; vertical-align: middle; } .top b { font-size: 16px; margin-left: 8px; vertical-align: middle; }
            .top .r { float: right; font-size: 10px; color: #c9d6de; margin-top: 8px; }
            .box { border: 1px solid #d7e6e5; border-top: 0; padding: 18px 20px; }
            h1 { font-size: 20px; margin: 0 0 4px; } .muted { color: #5d7282; }
            table { border-collapse: collapse; width: 100%; margin-top: 12px; } td { padding: 6px 0; border-bottom: 1px dashed #d7e6e5; vertical-align: top; } td.k { width: 120px; color: #5d7282; }
            .who { font-size: 17px; font-weight: bold; margin-top: 14px; } .qr { text-align: center; margin-top: 18px; } .qr img { width: 150px; }
            .code { font-size: 15px; letter-spacing: 2px; font-weight: bold; } .foot { margin-top: 14px; font-size: 9px; color: #5d7282; }
          </style></head><body>
          <div class="top"><span class="r">' . $h($L('ticketEt')) . '</span><img src="' . $h(FCPATH . 'img/logo.png') . '"><b>' . $h((new Trips())->settings()['brand']) . '</b></div>
          <div class="box">
            <h1>' . $h($b['kind'] === 'private' ? $L('bPrivate') : $b['title']) . '</h1><div class="muted">' . $h($when) . '</div>
            <div class="who">' . $h($p['name']) . '</div><div class="muted">' . $h($L('ticketN', [$n, count($b['participants'])])) . '</div>
            <table>'
            . $row($h($L('ticketBooking')), '<span class="code">' . $h($b['id']) . '</span>')
            . $row($h($L('partPassport')), $h($full['passport_no'] ?? $p['passport']))
            . $row($h($L('partBirth')), $h(tanggal($p['birthDate'])))
            . $row($h($L('ticketMeet')), $h($meet))
            . $flight . '</table>
            <div class="qr"><img src="' . self::qrPng($url) . '"><div class="muted">' . $h($L('ticketScan')) . '</div></div>
            <div class="foot">' . $h($L('ticketNote')) . '</div>
          </div></body></html>';

        $o = new Options();
        $o->set('isRemoteEnabled', false);
        $o->set('chroot', [FCPATH, WRITEPATH]);
        $dom = new Dompdf($o);
        $dom->loadHtml($html);
        $dom->setPaper('A5', 'portrait');
        $dom->render();

        return $dom->output();
    }
}
