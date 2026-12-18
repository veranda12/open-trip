<?php

namespace App\Controllers\Api;

use App\Libraries\AirLabs;
use App\Libraries\Audit;
use App\Libraries\Mailer;
use App\Libraries\Notify;
use App\Libraries\Totp;
use App\Libraries\Flights;
use App\Libraries\Geo;
use App\Libraries\Trips;

/** Owner panel endpoints. Everything except login is behind the ownerauth filter (see Config/Routes.php). */
class Owner extends BaseApi
{
    /**
     * Two steps when the owner has an authenticator app: password first (answer need2fa), then password and code again.
     * Limits: 5 tries a minute from one address, 8 steps in 15 minutes for one email (so guessing one account is slow from
     * anywhere). Every attempt goes to the audit log; a code works once.
     */
    public function login()
    {
        $in    = $this->body();
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $t     = service('throttler');
        if (! $t->check('login-' . md5($this->request->getIPAddress()), 5, MINUTE) || ! $t->check('login-em-' . md5($email), 8, 15 * MINUTE)) {
            Audit::log('login_blocked', $email, [], $email);

            return $this->error('Terlalu banyak percobaan masuk. Tunggu beberapa menit.', 429);
        }
        $db   = db_connect();
        $user = $db->table('users')->where('email', $email)->get()->getRowArray();
        // an unknown email is checked against a dummy hash too, so the answer time does not reveal which emails exist
        $ok = password_verify((string) ($in['password'] ?? ''), $user['password_hash'] ?? '$2y$12$wwTySwfwaw.m2JBaJ9cDmugJjyBkzALieci2Rz9L1e3qKj95beJEa');
        if (! $user || ! $ok) {
            Audit::log('login_fail', $email, [], $email);

            return $this->error('Email atau password salah.', 401);
        }
        if ($user['totp_secret']) {
            $code = trim((string) ($in['code'] ?? ''));
            if ($code === '') {
                return $this->response->setStatusCode(401)->setJSON(['message' => 'Masukkan kode 6 angka dari aplikasi autentikator.', 'need2fa' => true]);
            }
            $step = Totp::verify($user['totp_secret'], $code, $user['totp_last'] === null ? null : (int) $user['totp_last']);
            // the step is stored in the same statement that checks it is newer, so two requests cannot use one code
            $db->query('UPDATE users SET totp_last = ? WHERE id = ? AND (totp_last IS NULL OR totp_last < ?)', [$step, $user['id'], $step]);
            if ($step === null || $db->affectedRows() !== 1) {
                Audit::log('login_fail_code', $email, [], $email);

                return $this->response->setStatusCode(401)->setJSON(['message' => 'Kode salah atau sudah dipakai. Tunggu kode berikutnya.', 'need2fa' => true]);
            }
        }
        session()->regenerate(true);
        session()->set(['owner_id' => (int) $user['id'], 'owner_email' => $user['email'], 'owner_at' => time(), 'owner_seen' => time()]);
        Audit::log('login', $email, ['2fa' => (bool) $user['totp_secret']]);

        return $this->ok(['email' => $user['email']]);
    }

    public function logout()
    {
        Audit::log('logout');
        session()->destroy();

        return $this->ok();
    }

    public function data()
    {
        return $this->ok($this->payload($this->trips()));
    }

    /** Saving also fetches the schedule of new or changed flight numbers from AirLabs (failures end up as a note on the flight). */
    public function savePackage(string $id)
    {
        return $this->attempt(fn () => $this->done(function (Trips $t) use ($id) {
            $t->savePackage($id, $this->body());
            (new Flights())->lookupMissing($id);
        }));
    }

    public function deletePackage(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->deletePackage($id)));
    }

    public function saveDestination(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->saveDestination($id, $this->body())));
    }

    public function deleteDestination(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->deleteDestination($id)));
    }

    public function bookingStatus(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->setBookingStatus($id, (string) ($this->body()['status'] ?? ''))));
    }

    public function privatePrice(string $id)
    {
        // "Kirim tagihan": after the price is saved the customer gets the invoice email; the answer says how that went
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->setPrivatePrice($id, (int) ($this->body()['total'] ?? 0)), static fn () => ['mail' => Mailer::privateBill($id)]));
    }


    public function rejectBooking(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->rejectRequest($id, (string) ($this->body()['reason'] ?? ''))));
    }


    public function saveCustom(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->saveCustomCountry($id, $this->body())));
    }

    public function deleteCustom(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->deleteCustomCountry($id)));
    }

    /**
     * Free world list for the custom trip masters (GeoNames + OurAirports, imported by `php spark geo:import`).
     * GET owner/geo?q=            countries (name, Indonesian name, ISO codes, capital, number of cities)
     * GET owner/geo/CN/regions    provinces/states of a country
     * GET owner/geo/CN/cities?q=&region=&limit=&offset=   cities, biggest first, with a suggested airport code
     * Answers ready:false (and how to fill it) while the tables are empty.
     */
    public function geo()
    {
        return $this->attempt(function () {
            $g = new Geo();
            if (! $g->ready()) {
                return $this->ok(['ready' => false, 'howTo' => 'php spark geo:import', 'credit' => Geo::CREDIT, 'countries' => []]);
            }

            return $this->ok(['ready' => true, 'credit' => Geo::CREDIT, 'countries' => $g->countries((string) $this->request->getGet('q'))]);
        });
    }

    public function geoRegions(string $iso)
    {
        return $this->attempt(fn () => $this->ok(['regions' => (new Geo())->regions($this->iso($iso))]));
    }

    public function geoCities(string $iso)
    {
        return $this->attempt(fn () => $this->ok((new Geo())->cities($this->iso($iso), mb_substr((string) $this->request->getGet('q'), 0, 80),
            (string) $this->request->getGet('region'), (int) ($this->request->getGet('limit') ?: 50), (int) $this->request->getGet('offset'))));
    }

    private function iso(string $iso): string
    {
        if (! preg_match('/^[A-Za-z]{2}$/', $iso)) {
            throw new \App\Libraries\TripException('Kode negara harus 2 huruf, misalnya CN.', 404);
        }

        return strtoupper($iso);
    }

    public function customDemo()
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->loadCustomDemo()));
    }

    public function settings()
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->saveSettings($this->body())));
    }

    /** "Kirim pesan uji": sends a test message by the saved channel and says what happened. */
    public function notifyTest()
    {
        return $this->attempt(function () {
            Audit::log('notify_test');

            return $this->ok(['result' => Notify::test()]);
        });
    }

    public function reset()
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->resetDemo()));
    }

    /** id 0 = a new FAQ. */
    public function saveFaq(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->saveFaq((int) $id ?: null, $this->body())));
    }

    public function deleteFaq(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->deleteFaq((int) $id)));
    }

    public function moveFaq(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->moveFaq((int) $id, (int) ($this->body()['dir'] ?? 0))));
    }

    public function savePromo(string $code)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->savePromo($code, $this->body())));
    }

    public function deletePromo(string $code)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->deletePromo($code)));
    }

    public function waitStatus(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->setWaitStatus((int) $id, (string) ($this->body()['status'] ?? ''))));
    }

    public function deleteWait(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->deleteWait((int) $id)));
    }

    public function reviewApproved(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->setReviewApproved((int) $id, ! empty($this->body()['approved']))));
    }

    public function deleteReview(string $id)
    {
        return $this->attempt(fn () => $this->done(fn (Trips $t) => $t->deleteReview((int) $id)));
    }

    /** Stores a photo in public/uploads and returns its relative path for the image field. */
    public function upload()
    {
        $file = $this->request->getFile('image');
        if (! $file || ! $file->isValid()) {
            return $this->error('Gambar gagal diunggah.');
        }
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$file->getMimeType()] ?? null;
        if (! $ext || @getimagesize($file->getTempName()) === false) {
            return $this->error('File harus berupa foto JPG, PNG, atau WebP.');
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            return $this->error('Ukuran foto maksimal 5 MB.');
        }
        $name = date('Ym') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        $file->move(FCPATH . 'uploads', $name);

        return $this->ok(['path' => 'uploads/' . $name]);
    }

    /** After every change the panel gets the full fresh state back, so the page never shows stale seats or lists. */
    /** $extra: optional, runs after the write and adds its array to the answer (e.g. what happened to an email). */
    private function done(callable $write, ?callable $extra = null)
    {
        $t = $this->trips();
        $write($t);
        $more = $extra ? $extra() : [];
        // what changed: the address of the call plus its short plain fields (status, total, approved...), never images or long text
        $small = array_slice(array_filter($this->body(), static fn ($v, $k) => is_scalar($v) && strlen((string) $v) <= 80 && ! preg_match('/pass|token|secret/i', (string) $k), ARRAY_FILTER_USE_BOTH), 0, 8);
        Audit::log('owner_write', strtoupper($this->request->getMethod()) . ' ' . uri_string(), $small);

        return $this->ok($this->payload($t) + $more);
    }

    private function payload(Trips $t): array
    {
        return $t->state(true) + ['owner' => session('owner_email'), 'owner2fa' => (bool) db_connect()->table('users')->select('totp_secret')->where('id', (int) session('owner_id'))->get()->getRow()->totp_secret,
            'notify' => Notify::ready(),
            'audit' => db_connect()->table('audit_log')->orderBy('id', 'DESC')->limit(150)->get()->getResultArray(),
            'airlabs' => ['key' => AirLabs::hasKey(),
            'used' => (new AirLabs())->usedToday(), 'limit' => AirLabs::dailyLimit(), 'statusLimit' => AirLabs::statusLimit()]];
    }
}
