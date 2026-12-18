<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Paying open-trip bookings in full through Midtrans Snap.
 *
 * - start(): the owner of an unpaid booking gets a Snap token; an unexpired token is reused, otherwise a new Midtrans
 *   transaction is made with order_id "<booking code>-<attempt>" (Midtrans refuses a reused order_id). The Snap expiry
 *   is the booking's payment deadline, so nothing can be paid after the seats are released.
 * - sync(): asks Midtrans for the status of one order_id and applies it. Used by the notification webhook and by the
 *   customer's page after the popup closes. The notification body itself is never trusted, only Midtrans' answer.
 *   Idempotent: a second "settlement" for a paid booking changes nothing.
 */
class Payments
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null, private ?Midtrans $midtrans = null)
    {
        $this->db       = $db ?? db_connect();
        $this->midtrans = $midtrans ?? new Midtrans();
    }

    /** @return array{token:string} */
    public function start(string $code, int $customerId, string $lang): array
    {
        if (! Midtrans::ready()) {
            throw new TripException(lang('Site.payUnavailable'), 503);
        }
        (new Trips($this->db))->expireStale();
        $this->db->transException(true)->transStart();
        try {
            $b = $this->db->query('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [strtoupper($code)])->getRowArray();
            if (! $b) {
                throw new TripException(lang('Site.bookingNotFound'), 404);
            }
            if ((int) $b['customer_id'] !== $customerId) {
                throw new TripException(lang('Site.authNotYours'), 403);
            }
            // open trip: right after booking; private trip: after the owner sent the final price (setPrivatePrice)
            if ($b['status'] !== 'menunggu_pembayaran' || (int) $b['total'] < 1) {
                throw new TripException(lang('Site.payNotAllowed'), 409);
            }
            $now = time();
            if ($b['pay_token'] && $b['pay_token_until'] && strtotime($b['pay_token_until']) > $now + 60) {
                $this->db->transComplete();

                return ['token' => $b['pay_token']];
            }
            $until   = $b['expires_at'] ? strtotime($b['expires_at']) : $now + 24 * 3600;
            $minutes = (int) floor(($until - $now) / 60);
            if ($minutes < 2) {
                throw new TripException(lang('Site.payNotAllowed'), 409);
            }
            $attempt = (int) $b['pay_attempt'] + 1;
            $orderId = $b['id'] . '-' . $attempt;
            $name    = mb_substr(trim(($b['kind'] === 'private' ? ((string) $b['title'] !== '' ? $b['title'] : 'Custom trip ' . $b['id']) : $b['title']) . ' ' . ($b['date'] ? date('d-m-Y', strtotime($b['date'])) : '')), 0, 50);
            $url     = base_url(($lang === 'en' ? 'en/' : '') . 'pesanan/' . $b['id']);
            try {
                $snap = $this->midtrans->createSnap([
                    'transaction_details' => ['order_id' => $orderId, 'gross_amount' => (int) $b['total']],
                    'item_details'        => [['id' => (string) ($b['package_id'] ?: 'custom'), 'price' => (int) $b['total'], 'quantity' => 1, 'name' => $name]],
                    'customer_details'    => ['first_name' => mb_substr($b['name'], 0, 50), 'email' => (string) $b['email'], 'phone' => (string) $b['wa']],
                    'expiry'              => ['start_time' => date('Y-m-d H:i:s O', $now), 'unit' => 'minute', 'duration' => $minutes],
                    'callbacks'           => ['finish' => $url],
                ]);
            } catch (RuntimeException $e) {
                log_message('error', '[midtrans] snap for {id} failed: {msg}', ['id' => $orderId, 'msg' => $e->getMessage()]);

                throw new TripException(lang('Site.payUnavailable'), 502);
            }
            $this->db->table('bookings')->where('id', $b['id'])->update(['pay_attempt' => $attempt, 'pay_order_id' => $orderId,
                'pay_token' => $snap['token'], 'pay_token_until' => date('Y-m-d H:i:s', $now + $minutes * 60), 'updated_at' => date('Y-m-d H:i:s')]);
            $this->db->transComplete();

            return ['token' => $snap['token']];
        } catch (TripException $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /** Customer came back from the popup: apply the latest Midtrans status of their booking. Returns the booking status. */
    public function check(string $code, int $customerId): string
    {
        $b = $this->db->table('bookings')->where('id', strtoupper($code))->get()->getRowArray();
        if (! $b) {
            throw new TripException(lang('Site.bookingNotFound'), 404);
        }
        if ((int) $b['customer_id'] !== $customerId) {
            throw new TripException(lang('Site.authNotYours'), 403);
        }
        if ($b['pay_order_id'] && $b['status'] !== 'lunas') {
            try {
                $this->sync($b['pay_order_id']);
            } catch (RuntimeException $e) {
                log_message('error', '[midtrans] check {id}: {msg}', ['id' => $b['pay_order_id'], 'msg' => $e->getMessage()]);

                throw new TripException(lang('Site.payUnavailable'), 502);
            }
        }

        return (string) $this->db->table('bookings')->select('status')->where('id', $b['id'])->get()->getRow()->status;
    }

    /**
     * Applies Midtrans' status of one order_id. Returns what happened (for the log/tests): paid, already, ignored, ...
     *
     * @throws RuntimeException when Midtrans cannot be asked (the webhook then answers 5xx so Midtrans retries)
     */
    public function sync(string $orderId): string
    {
        if (! preg_match('/^(JA[A-Z0-9]{8})-\d{1,5}$/', $orderId, $m)) {
            return 'unknown-order';
        }
        $tx = $this->midtrans->status($orderId);
        if (! $tx || ($tx['order_id'] ?? '') !== $orderId) {
            return 'no-transaction';
        }
        $st   = (string) ($tx['transaction_status'] ?? '');
        $paid = $st === 'settlement' || ($st === 'capture' && in_array($tx['fraud_status'] ?? 'accept', ['accept', ''], true));
        if (! $paid) {
            if (in_array($st, ['expire', 'cancel', 'deny', 'failure'], true)) {
                // that Snap transaction is over: the next "Bayar" click makes a new one
                $this->db->table('bookings')->where('id', $m[1])->where('pay_order_id', $orderId)->update(['pay_token' => null, 'pay_token_until' => null]);
            }

            return 'status-' . $st;
        }

        return $this->markPaid($m[1], $orderId, (int) round((float) ($tx['gross_amount'] ?? 0)), (string) ($tx['payment_type'] ?? ''));
    }

    private function markPaid(string $id, string $orderId, int $gross, string $method): string
    {
        $this->db->transException(true)->transStart();
        try {
            $b = $this->db->query('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$id])->getRowArray();
            if (! $b) {
                $this->db->transComplete();
                log_message('error', '[midtrans] paid order {o} has no booking', ['o' => $orderId]);

                return 'no-booking';
            }
            if ($b['paid_at']) {
                $this->db->transComplete();

                return 'already';
            }
            $now  = date('Y-m-d H:i:s');
            $data = ['paid_at' => $now, 'pay_method' => mb_substr($method, 0, 40), 'pay_order_id' => $orderId, 'pay_token' => null, 'pay_token_until' => null, 'updated_at' => $now];
            $out  = 'paid';
            if ($gross !== (int) $b['total']) {
                $data['pay_note'] = 'Nominal dibayar Rp ' . number_format($gross, 0, ',', '.') . ' tidak sama dengan total pesanan. Periksa di dashboard Midtrans.';
                $out              = 'amount-mismatch';
            } elseif ($b['status'] === 'menunggu_pembayaran' || $b['status'] === 'lunas') {
                $data['status'] = 'lunas';
            } elseif (in_array($b['status'], ['kedaluwarsa', 'dibatalkan'], true)) {
                // paid right at the deadline or just after the customer cancelled: take the seats again if still free
                try {
                    (new Trips($this->db))->moveSeats($b, 'lunas');
                    $data['status']   = 'lunas';
                    $data['pay_note'] = 'Dibayar setelah pesanan ' . $b['status'] . '; kursi diambil lagi.';
                    $out              = 'paid-reopened';
                } catch (TripException) {
                    $data['pay_note'] = 'Dibayar setelah pesanan ' . $b['status'] . ', tapi kursi sudah tidak cukup. Hubungi customer dan refund manual.';
                    $out              = 'paid-no-seats';
                }
            }
            $this->db->table('bookings')->where('id', $id)->update($data);
            $this->db->transComplete();
        } catch (TripException $e) {
            $this->db->transRollback();

            throw $e;
        }
        if ($out !== 'paid') {
            log_message('warning', '[midtrans] {o}: {out}', ['o' => $orderId, 'out' => $out]);
        }

        return $out;
    }
}
