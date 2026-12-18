<?php

namespace App\Controllers\Api;

use App\Libraries\CustomerData;
use App\Libraries\Customers;

/** Customer sign-up, sign-in and account. All routes go through the xhr filter (see Config/Routes.php). */
class Account extends BaseApi
{
    /**
     * Attempt limits; false = too many. The per-IP limit is loose because many mobile customers share one IP
     * (carrier NAT); the strict limit is per email, which is what password guessing targets.
     */
    private function allowed(string $what, int $perIp, int $seconds, string $email = '', int $perEmail = 0): bool
    {
        $t  = service('throttler');
        $ok = $t->check($what . '-ip-' . md5($this->request->getIPAddress()), $perIp, $seconds);

        return $email === '' ? $ok : $ok && $t->check($what . '-em-' . md5(strtolower(trim($email))), $perEmail, $seconds);
    }

    public function register()
    {
        $lang = $this->lang();

        return $this->attempt(function () use ($lang) {
            if (! $this->allowed('register', 10, MINUTE)) {
                return $this->error(lang('Site.tooMany'), 429);
            }

            $in = $this->body();
            (new Customers())->register($in, $lang, Customers::safeNext((string) ($in['next'] ?? ''), $lang));

            return $this->response->setStatusCode(201)->setJSON(['message' => lang('Site.authVerifySent')]);
        });
    }

    /** Sends the verification link again; like "forgot", the answer does not tell whether the email is registered. */
    public function verify()
    {
        $lang = $this->lang();

        return $this->attempt(function () use ($lang) {
            $in    = $this->body();
            $email = (string) ($in['email'] ?? '');
            if (! $this->allowed('verify', 20, 15 * MINUTE, $email, 3)) {
                return $this->error(lang('Site.tooMany'), 429);
            }
            (new Customers())->resendVerification($email, $lang, Customers::safeNext((string) ($in['next'] ?? ''), $lang));

            return $this->ok(['message' => lang('Site.authVerifySent')]);
        });
    }

    public function login()
    {
        $this->lang();

        return $this->attempt(function () {
            $in = $this->body();
            if (! $this->allowed('clogin', 40, 5 * MINUTE, (string) ($in['email'] ?? ''), 8)) {
                return $this->error(lang('Site.tooMany'), 429);
            }

            return $this->ok((new Customers())->login((string) ($in['email'] ?? ''), (string) ($in['password'] ?? '')));
        });
    }

    public function logout()
    {
        Customers::logout();

        return $this->ok();
    }

    public function forgot()
    {
        $lang = $this->lang();

        return $this->attempt(function () use ($lang) {
            $email = (string) ($this->body()['email'] ?? '');
            if (! $this->allowed('forgot', 20, 15 * MINUTE, $email, 3)) {
                return $this->error(lang('Site.tooMany'), 429);
            }
            (new Customers())->requestReset($email, $lang);

            return $this->ok(['message' => lang('Site.authResetSent')]);
        });
    }

    public function reset()
    {
        $this->lang();

        return $this->attempt(function () {
            if (! $this->allowed('reset', 20, 15 * MINUTE)) {
                return $this->error(lang('Site.tooMany'), 429);
            }
            $in = $this->body();

            return $this->ok((new Customers())->resetPassword((string) ($in['token'] ?? ''), (string) ($in['password'] ?? '')));
        });
    }

    public function profile()
    {
        $this->lang();

        return $this->attempt(fn () => $this->ok((new Customers())->updateProfile(Customers::current()['id'], $this->body())));
    }

    public function password()
    {
        $this->lang();

        return $this->attempt(function () {
            if (! $this->allowed('cpw', 5, 15 * MINUTE)) {
                return $this->error(lang('Site.tooMany'), 429);
            }
            $in = $this->body();
            (new Customers())->changePassword(Customers::current()['id'], (string) ($in['current'] ?? ''), (string) ($in['password'] ?? ''));

            return $this->ok();
        });
    }

    public function photo()
    {
        $this->lang();

        return $this->attempt(function () {
            if (! $this->allowed('photo', 20, 15 * MINUTE)) {
                return $this->error(lang('Site.tooMany'), 429);
            }

            return $this->ok(['photo' => (new CustomerData())->setPhoto(Customers::current()['id'], $this->request->getFile('photo'))]);
        });
    }

    public function photoDelete()
    {
        $this->lang();

        return $this->attempt(function () {
            (new CustomerData())->removePhoto(Customers::current()['id']);

            return $this->ok();
        });
    }

    public function favorite(string $id)
    {
        $this->lang();

        return $this->attempt(function () use ($id) {
            (new CustomerData())->setFavorite(Customers::current()['id'], $id, true);

            return $this->ok();
        });
    }

    public function unfavorite(string $id)
    {
        $this->lang();

        return $this->attempt(function () use ($id) {
            (new CustomerData())->setFavorite(Customers::current()['id'], $id, false);

            return $this->ok();
        });
    }

    /** Adds (POST) or edits (PUT /travelers/{id}) a saved traveller; answers with the fresh list. */
    public function travelerSave(?string $id = null)
    {
        $this->lang();

        return $this->attempt(fn () => $this->ok(['travelers' => (new CustomerData())->saveTraveler(Customers::current()['id'], $id === null ? null : (int) $id, $this->body())]));
    }

    public function travelerDelete(string $id)
    {
        $this->lang();

        return $this->attempt(fn () => $this->ok(['travelers' => (new CustomerData())->deleteTraveler(Customers::current()['id'], (int) $id)]));
    }
}
