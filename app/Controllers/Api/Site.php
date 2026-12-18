<?php

namespace App\Controllers\Api;

use App\Libraries\Customers;

/** Public endpoints used by the customer pages. */
class Site extends BaseApi
{
    public function data()
    {
        return $this->ok($this->trips()->state(false, $this->lang()));
    }

    /** Per-IP limit for customer writes; false = too many. */
    private function allowed(string $what, int $perMinute): bool
    {
        return service('throttler')->check($what . '-' . md5($this->request->getIPAddress()), $perMinute, MINUTE);
    }

    public function createBooking()
    {
        $lang = $this->lang();

        return $this->attempt(function () use ($lang) {
            if (! $this->allowed('book', 20)) {
                return $this->error(lang('Site.tooMany'), 429);
            }

            return $this->response->setStatusCode(201)->setJSON($this->trips()->createBooking($this->body(), $lang, Customers::current()));
        });
    }

    public function booking(string $id)
    {
        $this->lang();
        $b = $this->trips()->publicBooking($id, Customers::current()['id'] ?? null);

        return $b ? $this->ok($b) : $this->error(lang('Site.bookingNotFound'), 404);
    }

    /** Taken dates of a package's private trip, for the "cek ketersediaan" button on the package page. */
    public function privateAvailability(string $id)
    {
        $this->lang();

        return $this->attempt(function () use ($id) {
            if (! $this->allowed('avail', 60)) {
                return $this->error(lang('Site.tooMany'), 429);
            }

            return $this->ok($this->trips()->privateAvailability($id));
        });
    }

    public function promo(string $code)
    {
        $this->lang();

        return $this->attempt(function () use ($code) {
            if (! $this->allowed('promo', 30)) {
                return $this->error(lang('Site.tooMany'), 429);
            }

            return $this->ok($this->trips()->promo($code));
        });
    }

    public function participants(string $code)
    {
        $this->lang();

        return $this->attempt(function () use ($code) {
            if (! $this->allowed('part', 20)) {
                return $this->error(lang('Site.tooMany'), 429);
            }

            return $this->ok($this->trips()->saveParticipants($code, (array) ($this->body()['participants'] ?? []), Customers::current()['id']));
        });
    }

    public function cancel(string $code)
    {
        $this->lang();

        return $this->attempt(function () use ($code) {
            if (! $this->allowed('cancel', 10)) {
                return $this->error(lang('Site.tooMany'), 429);
            }
            $this->trips()->cancelBooking($code, Customers::current()['id']);

            return $this->ok();
        });
    }

    public function review(string $code)
    {
        $this->lang();

        return $this->attempt(function () use ($code) {
            if (! $this->allowed('review', 5)) {
                return $this->error(lang('Site.tooMany'), 429);
            }
            $this->trips()->createReview($code, $this->body(), Customers::current()['id']);

            return $this->ok();
        });
    }

    public function waitlist()
    {
        $lang = $this->lang();

        return $this->attempt(function () use ($lang) {
            if (! $this->allowed('wait', 10)) {
                return $this->error(lang('Site.tooMany'), 429);
            }
            $this->trips()->joinWaitlist($this->body(), $lang);

            return $this->response->setStatusCode(201)->setJSON(['ok' => true]);
        });
    }
}
