<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Customer accounts: needed to book, pay, and fill in traveller data; browsing stays open to everyone.
 *
 * Security: passwords with password_hash (rehash on login when the default changes); the session id is renewed on
 * login/logout; session_ver in the row and the session must match, so changing or resetting the password signs out
 * every other session; reset links carry a random token of which only the sha256 is stored, valid 60 minutes, single
 * use; login and reset answers do not reveal whether an email is registered (except on sign-up).
 *
 * Sign-up by form needs a verified email before the first login (link mailed, valid 24 hours, single use, only the sha256
 * stored); Google sign-in gives a verified email right away. An account made with Google has no password until the
 * customer sets one through "Lupa password". Linking Google to an unverified form account drops that account's password,
 * so whoever pre-registered someone else's address cannot keep access.
 */
class Customers
{
    private const RESET_MINUTES  = 60;
    private const VERIFY_MINUTES = 24 * 60;

    private static ?array $current = null;
    private static bool $loaded    = false;

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** Logged-in customer of this request ({id, name, email, wa}) or null. */
    public static function current(): ?array
    {
        if (self::$loaded) {
            return self::$current;
        }
        self::$loaded = true;
        $id = (int) session('customer_id');
        if ($id < 1) {
            return null;
        }
        $r = db_connect()->table('customers')->where('id', $id)->get()->getRowArray();
        if (! $r || (int) $r['session_ver'] !== (int) session('customer_ver')) {
            session()->remove(['customer_id', 'customer_ver']);

            return null;
        }

        return self::$current = self::out($r);
    }

    /** A return path that stays on this site (relative, no scheme); the account page when it is empty or odd. */
    public static function safeNext(string $n, string $lang): string
    {
        return $n !== '' && strlen($n) < 300 && preg_match('~^[A-Za-z0-9_.-][A-Za-z0-9/_.?=&%#-]*$~', $n) ? $n : ($lang === 'en' ? 'en/akun' : 'akun');
    }

    private static function out(array $r): array
    {
        return ['id' => (int) $r['id'], 'name' => $r['name'], 'email' => $r['email'], 'wa' => $r['wa'], 'hasPw' => $r['password_hash'] !== null, 'photo' => (string) ($r['photo'] ?? ''), 'address' => (string) ($r['address'] ?? ''),
            'since' => (string) $r['created_at']];
    }

    private static function startSession(array $r): void
    {
        session()->regenerate(true);
        session()->set(['customer_id' => (int) $r['id'], 'customer_ver' => (int) $r['session_ver']]);
        self::$current = self::out($r);
        self::$loaded  = true;
    }

    public static function logout(): void
    {
        session()->remove(['customer_id', 'customer_ver']);
        session()->regenerate(true);
        self::$current = null;
    }

    /** Creates the account unverified and mails the link; the customer is not signed in until the link is opened. */
    public function register(array $in, string $lang, string $next = ''): void
    {
        $name  = trim((string) ($in['name'] ?? ''));
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $wa    = trim((string) ($in['wa'] ?? ''));
        $pw    = (string) ($in['password'] ?? '');
        self::checkContact($name, $wa);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160) {
            throw new TripException(lang('Site.badEmail'));
        }
        self::checkPassword($pw, $email);
        if ($this->db->table('customers')->where('email', $email)->countAllResults() > 0) {
            throw new TripException(lang('Site.authEmailUsed'), 409);
        }
        $now = date('Y-m-d H:i:s');
        $row = ['name' => $name, 'email' => $email, 'wa' => $wa, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
            'session_ver' => 1, 'lang' => $lang === 'en' ? 'en' : 'id', 'created_at' => $now, 'updated_at' => $now];
        $this->db->table('customers')->insert($row);
        $row['id'] = $this->db->insertID();
        $this->sendVerification($row, $lang, $next);
    }

    /** Mails a new verification link (older ones stop working). Does nothing for accounts that need none. */
    public function resendVerification(string $email, string $lang, string $next = ''): void
    {
        $r = $this->db->table('customers')->where('email', strtolower(trim($email)))->get()->getRowArray();
        if ($r && $r['email_verified_at'] === null && $r['password_hash'] !== null) {
            $this->sendVerification($r, $lang, $next);
        }
    }

    private function sendVerification(array $r, string $lang, string $next): void
    {
        $token = bin2hex(random_bytes(32));
        $this->db->table('email_verifications')->where('customer_id', $r['id'])->delete();
        $this->db->table('email_verifications')->insert(['token_hash' => hash('sha256', $token), 'customer_id' => $r['id'],
            'expires_at' => date('Y-m-d H:i:s', time() + self::VERIFY_MINUTES * 60), 'created_at' => date('Y-m-d H:i:s')]);
        // system emails are always in English, and so is the page the link opens
        $link = base_url('en/verifikasi-email?t=' . $token . ($next !== '' ? '&next=' . rawurlencode($next) : ''));
        $this->mail($r, lang('Site.verifySubject', [], 'en'), lang('Site.verifyBody', [$r['name'], $link], 'en'));
        if (ENVIRONMENT !== 'production') {
            log_message('info', '[customers] verification link for customer {id}: {link}', ['id' => $r['id'], 'link' => $link]);
        }
    }

    /** Marks the email of a verification link as verified and signs the customer in; false when the link is not valid. */
    public function verifyEmail(string $token): bool
    {
        $t = $token === '' ? null : $this->db->table('email_verifications')->where('token_hash', hash('sha256', $token))->where('expires_at >', date('Y-m-d H:i:s'))->get()->getRowArray();
        $r = $t ? $this->db->table('customers')->where('id', $t['customer_id'])->get()->getRowArray() : null;
        if (! $r) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('customers')->where('id', $r['id'])->update(['email_verified_at' => $r['email_verified_at'] ?? $now, 'updated_at' => $now]);
        $this->db->table('email_verifications')->where('customer_id', $r['id'])->delete();
        self::startSession($r);

        return true;
    }

    /**
     * Signs in the Google user {sub, email, name}: by Google id, else by email (account gets linked), else a new account.
     * The caller has checked that Google says the email is verified.
     */
    public function loginWithGoogle(array $g, string $lang): array
    {
        $now = date('Y-m-d H:i:s');
        $r   = $this->db->table('customers')->where('google_id', $g['sub'])->get()->getRowArray()
            ?? $this->db->table('customers')->where('email', $g['email'])->get()->getRowArray();
        if (! $r) {
            $r = ['name' => mb_substr($g['name'] !== '' ? $g['name'] : strstr($g['email'], '@', true), 0, 120), 'email' => $g['email'], 'wa' => '',
                'google_id' => $g['sub'], 'password_hash' => null, 'email_verified_at' => $now, 'session_ver' => 1,
                'lang' => $lang === 'en' ? 'en' : 'id', 'created_at' => $now, 'updated_at' => $now];
            $this->db->table('customers')->insert($r);
            $r['id'] = $this->db->insertID();
        } elseif ($r['google_id'] === null || $r['email_verified_at'] === null) {
            $upd = ['google_id' => $r['google_id'] ?? $g['sub'], 'email_verified_at' => $r['email_verified_at'] ?? $now, 'updated_at' => $now];
            if ($r['email_verified_at'] === null) { // never verified: the password may be from someone else's pre-registration
                $upd += ['password_hash' => null, 'session_ver' => (int) $r['session_ver'] + 1];
            }
            $this->db->table('customers')->where('id', $r['id'])->update($upd);
            $r = $upd + $r;
        } elseif ($r['google_id'] !== $g['sub']) {
            throw new TripException(lang('Site.authGoogleFail'), 409); // the address is tied to a different Google account
        }
        $this->db->table('email_verifications')->where('customer_id', $r['id'])->delete();
        self::startSession($r);

        return self::out($r);
    }

    public function login(string $email, string $pw): array
    {
        $email = strtolower(trim($email));
        $r     = $email === '' ? null : $this->db->table('customers')->where('email', $email)->get()->getRowArray();
        if ($r && $r['password_hash'] === null) { // made with Google; sign-up already tells that an email is taken
            throw new TripException(lang('Site.authUseGoogle'), 401);
        }
        // Verify against a dummy hash when the email is unknown, so the answer time does not tell which emails exist.
        $ok = password_verify($pw, $r['password_hash'] ?? '$2y$12$wwTySwfwaw.m2JBaJ9cDmugJjyBkzALieci2Rz9L1e3qKj95beJEa');
        if (! $r || ! $ok) {
            throw new TripException(lang('Site.authBadLogin'), 401);
        }
        if ($r['email_verified_at'] === null) { // only said after the right password, so it reveals nothing to a stranger
            throw new TripException(lang('Site.authUnverified'), 403);
        }
        if (password_needs_rehash($r['password_hash'], PASSWORD_DEFAULT)) {
            $this->db->table('customers')->where('id', $r['id'])->update(['password_hash' => password_hash($pw, PASSWORD_DEFAULT)]);
        }
        self::startSession($r);

        return self::out($r);
    }

    public function updateProfile(int $id, array $in): array
    {
        $name    = trim((string) ($in['name'] ?? ''));
        $wa      = trim((string) ($in['wa'] ?? ''));
        $address = trim((string) ($in['address'] ?? ''));
        self::checkContact($name, $wa);
        if (mb_strlen($address) > 255) {
            throw new TripException(lang('Site.tooLong'));
        }
        $this->db->table('customers')->where('id', $id)->update(['name' => $name, 'wa' => $wa, 'address' => $address !== '' ? $address : null, 'updated_at' => date('Y-m-d H:i:s')]);
        self::$loaded = false;

        return self::current();
    }

    /** Other sessions of this account are signed out; this one continues with a new session id. */
    public function changePassword(int $id, string $current, string $new): void
    {
        $r = $this->db->table('customers')->where('id', $id)->get()->getRowArray();
        if (! $r || $r['password_hash'] === null || ! password_verify($current, $r['password_hash'])) {
            throw new TripException(lang('Site.authPwWrong'));
        }
        self::checkPassword($new, $r['email']);
        $this->setPassword($r, $new);
    }

    /** Always succeeds from the caller's view; a link is only made and mailed when the email belongs to an account. */
    public function requestReset(string $email, string $lang): void
    {
        $r = $this->db->table('customers')->where('email', strtolower(trim($email)))->get()->getRowArray();
        if (! $r) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        $this->db->table('password_resets')->where('customer_id', $r['id'])->delete();
        $this->db->table('password_resets')->insert(['token_hash' => hash('sha256', $token), 'customer_id' => $r['id'],
            'expires_at' => date('Y-m-d H:i:s', time() + self::RESET_MINUTES * 60), 'created_at' => date('Y-m-d H:i:s')]);
        $link = base_url('en/reset-password?t=' . $token);
        $this->mail($r, lang('Site.resetSubject', [], 'en'), lang('Site.resetBody', [$r['name'], $link, self::RESET_MINUTES], 'en'));
        if (ENVIRONMENT !== 'production') {
            log_message('info', '[customers] reset link for customer {id}: {link}', ['id' => $r['id'], 'link' => $link]);
        }
    }

    /** Sets the new password from a reset link and signs the customer in. */
    public function resetPassword(string $token, string $new): array
    {
        $t = $this->db->table('password_resets')->where('token_hash', hash('sha256', $token))->where('expires_at >', date('Y-m-d H:i:s'))->get()->getRowArray();
        $r = $t ? $this->db->table('customers')->where('id', $t['customer_id'])->get()->getRowArray() : null;
        if (! $r) {
            throw new TripException(lang('Site.authResetBad'));
        }
        self::checkPassword($new, $r['email']);
        $this->setPassword($r, $new);

        return self::current();
    }

    public function validResetToken(string $token): bool
    {
        return $token !== '' && $this->db->table('password_resets')->where('token_hash', hash('sha256', $token))
            ->where('expires_at >', date('Y-m-d H:i:s'))->countAllResults() > 0;
    }

    private function setPassword(array $r, string $new): void
    {
        $ver = (int) $r['session_ver'] + 1;
        $this->db->table('customers')->where('id', $r['id'])->update(['password_hash' => password_hash($new, PASSWORD_DEFAULT),
            'session_ver' => $ver, 'email_verified_at' => $r['email_verified_at'] ?? date('Y-m-d H:i:s'), // a reset link proves the inbox too
            'updated_at' => date('Y-m-d H:i:s')]);
        $this->db->table('password_resets')->where('customer_id', $r['id'])->delete();
        self::startSession(['session_ver' => $ver] + $r);
    }

    /** Bookings of an account, newest first, for the order lists (cek pesanan and account page). */
    public function bookings(int $id): array
    {
        (new Trips($this->db))->expireStale(); // so unpaid bookings past their deadline show as expired

        return array_map(static fn ($r) => ['id' => $r['id'], 'kind' => $r['kind'], 'status' => $r['status'], 'title' => $r['title'],
            'date' => $r['date'], 'people' => (int) ($r['kind'] === 'open' ? $r['qty'] : $r['pax']), 'total' => (int) $r['total'],
            'expiresAt' => $r['expires_at'], 'createdAt' => $r['created_at']],
            $this->db->table('bookings')->where('customer_id', $id)->orderBy('created_at', 'DESC')->get()->getResultArray());
    }

    private function mail(array $r, string $subject, string $body): void
    {
        $from = (string) config('Email')->fromEmail ?: (string) ((new Trips($this->db))->settings()['email'] ?? '');
        if ($from === '') {
            log_message('warning', '[customers] no sender address (email.fromEmail in .env), mail to customer {id} not sent', ['id' => $r['id']]);

            return;
        }
        if (! Mailer::deliverable($r['email'])) { // reserved test domains (example.com...) would only bounce
            log_message('info', '[customers] {e} is a reserved test domain, mail to customer {id} not sent', ['e' => $r['email'], 'id' => $r['id']]);

            return;
        }
        $mail = service('email');
        $mail->setFrom($from, (string) config('Email')->fromName ?: (new Trips($this->db))->settings()['brand']);
        $mail->setTo($r['email']);
        $mail->setSubject($subject);
        $mail->setMessage($body);
        if (! $mail->send(false)) {
            log_message('error', '[customers] mail to customer {id} failed: {err}', ['id' => $r['id'], 'err' => strip_tags($mail->printDebugger(['headers']))]);
        }
    }

    private static function checkContact(string $name, string $wa): void
    {
        if ($name === '' || strlen(preg_replace('/\D/', '', $wa)) < 8) {
            throw new TripException(lang('Site.needNameWa'));
        }
        if (mb_strlen($name) > 120 || strlen($wa) > 30) {
            throw new TripException(lang('Site.tooLong'));
        }
    }

    private static function checkPassword(string $pw, string $email): void
    {
        if (mb_strlen($pw) < 8) {
            throw new TripException(lang('Site.authPwShort'));
        }
        if (strlen($pw) > 72) { // bcrypt only reads the first 72 bytes
            throw new TripException(lang('Site.authPwLong'));
        }
        if (strtolower($pw) === strtolower($email)) {
            throw new TripException(lang('Site.authPwEmail'));
        }
    }
}
