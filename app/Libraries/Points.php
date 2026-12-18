<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Loyalty points, derived from bookings instead of kept in a ledger, so nothing can get out of step:
 *  - a paid (lunas) booking earns EARN_PERCENT of what was paid (1 point = Rp1);
 *  - points used on a booking (bookings.points_used) count until that booking is cancelled or expires, which gives them back;
 *  - a paid booking that is later cancelled stops counting as earned.
 * One booking can be paid at most MAX_REDEEM_PERCENT with points. The balance shown never goes below 0.
 */
class Points
{
    public const EARN_PERCENT       = 1;
    public const MAX_REDEEM_PERCENT = 50;

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public static function earnFor(int $paid): int
    {
        return intdiv($paid * self::EARN_PERCENT, 100);
    }

    /** Most points that may go into a booking of $payable rupiah (after promo) when $balance is available. */
    public static function maxUse(int $payable, int $balance): int
    {
        return max(0, min($balance, intdiv($payable * self::MAX_REDEEM_PERCENT, 100)));
    }

    public function balance(int $customerId): int
    {
        $r = $this->db->query("SELECT COALESCE(SUM(CASE WHEN status = 'lunas' THEN FLOOR(total * ? / 100) ELSE 0 END), 0) earned,
            COALESCE(SUM(CASE WHEN status NOT IN ('dibatalkan', 'kedaluwarsa') THEN points_used ELSE 0 END), 0) used
            FROM bookings WHERE customer_id = ?", [self::EARN_PERCENT, $customerId])->getRowArray();

        return max(0, (int) $r['earned'] - (int) $r['used']);
    }

    /** Lines of the history, newest first: [{bookingId, title, date, points}] with a negative number for points used. */
    public function history(int $customerId): array
    {
        $out = [];
        foreach ($this->db->table('bookings')->where('customer_id', $customerId)->orderBy('updated_at', 'DESC')->get()->getResultArray() as $b) {
            $title = $b['kind'] === 'private' ? '' : (string) $b['title'];
            if ($b['status'] === 'lunas' && self::earnFor((int) $b['total']) > 0) {
                $out[] = ['bookingId' => $b['id'], 'title' => $title, 'kind' => $b['kind'], 'date' => $b['paid_at'] ?: $b['updated_at'], 'points' => self::earnFor((int) $b['total'])];
            }
            if ((int) $b['points_used'] > 0 && ! in_array($b['status'], ['dibatalkan', 'kedaluwarsa'], true)) {
                $out[] = ['bookingId' => $b['id'], 'title' => $title, 'kind' => $b['kind'], 'date' => $b['created_at'], 'points' => -(int) $b['points_used']];
            }
        }
        usort($out, static fn ($a, $b) => strcmp($b['date'], $a['date']));

        return $out;
    }
}
