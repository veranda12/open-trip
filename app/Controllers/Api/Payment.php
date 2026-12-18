<?php

namespace App\Controllers\Api;

use App\Libraries\Customers;
use App\Libraries\Payments;
use RuntimeException;

/** Midtrans Snap: start paying a booking, re-check after the popup, and Midtrans' payment notification (webhook). */
class Payment extends BaseApi
{
    private function allowed(string $what, int $perMinute): bool
    {
        return service('throttler')->check($what . '-' . md5($this->request->getIPAddress()), $perMinute, MINUTE);
    }

    public function start(string $code)
    {
        $lang = $this->lang();

        return $this->attempt(function () use ($code, $lang) {
            if (! $this->allowed('pay', 20)) {
                return $this->error(lang('Site.tooMany'), 429);
            }

            return $this->ok((new Payments())->start($code, Customers::current()['id'], $lang));
        });
    }

    public function check(string $code)
    {
        $this->lang();

        return $this->attempt(function () use ($code) {
            if (! $this->allowed('paycheck', 30)) {
                return $this->error(lang('Site.tooMany'), 429);
            }

            return $this->ok(['status' => (new Payments())->check($code, Customers::current()['id'])]);
        });
    }

    /**
     * Notification URL for the Midtrans dashboard: https://<domain>/api/midtrans/notify.
     * Only the order_id is read from the body; the status is fetched from Midtrans, so a forged call cannot mark a booking
     * paid. 200 = handled (also for unknown orders, so Midtrans stops retrying); 5xx = Midtrans could not be asked, retry.
     */
    public function notify()
    {
        if (! $this->allowed('mtnotify', 120)) {
            return $this->error('too many', 429);
        }
        $orderId = (string) ($this->body()['order_id'] ?? '');
        if ($orderId === '' || strlen($orderId) > 50) {
            return $this->error('order_id missing', 400);
        }
        try {
            $out = (new Payments())->sync($orderId);
        } catch (RuntimeException $e) {
            log_message('error', '[midtrans] notify {o}: {msg}', ['o' => $orderId, 'msg' => $e->getMessage()]);

            return $this->error('status unavailable', 503);
        }
        log_message('info', '[midtrans] notify {o}: {out}', ['o' => $orderId, 'out' => $out]);

        return $this->ok(['ok' => true, 'result' => $out]);
    }
}
