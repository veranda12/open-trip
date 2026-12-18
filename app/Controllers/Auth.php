<?php

namespace App\Controllers;

use App\Libraries\Customers;
use App\Libraries\GoogleAuth;
use App\Libraries\TripException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Sign in with Google: /auth/google sends the browser to Google, /auth/google/callback is where Google sends it back.
 * The language and the page to return to travel in the session; the state value ties the callback to this browser.
 */
class Auth extends BaseController
{
    protected $helpers = ['trip', 'url'];

    public function google(): RedirectResponse
    {
        $lang = $this->request->getGet('lang') === 'en' ? 'en' : 'id';
        if (! GoogleAuth::enabled()) {
            return $this->back($lang, 'googleOff');
        }
        if (! service('throttler')->check('google-ip-' . md5($this->request->getIPAddress()), 20, MINUTE)) {
            return $this->back($lang, 'googleFail');
        }
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        session()->set('google', ['state' => $state, 'nonce' => $nonce, 'lang' => $lang,
            'next' => Customers::safeNext((string) $this->request->getGet('next'), $lang), 'at' => time()]);

        return redirect()->to(GoogleAuth::authUrl($state, $nonce));
    }

    public function callback(): RedirectResponse
    {
        $s = session()->get('google');
        session()->remove('google'); // single use, whatever happens next
        $lang = ($s['lang'] ?? 'id') === 'en' ? 'en' : 'id';
        site_lang($lang);
        if (! is_array($s) || time() - (int) $s['at'] > 600 || ! hash_equals((string) $s['state'], (string) $this->request->getGet('state'))) {
            return $this->back($lang, 'googleFail');
        }
        $code = (string) $this->request->getGet('code');
        if ($code === '') { // the user pressed Cancel at Google, or Google reported an error
            return $this->back($lang, $this->request->getGet('error') === 'access_denied' ? '' : 'googleFail');
        }
        try {
            $claims = (new GoogleAuth())->claims($code, (string) $s['nonce']);
            $me = (new Customers())->loginWithGoogle($claims, $lang);
        } catch (TripException $e) {
            return $this->back($lang, $e->status === 403 ? 'googleEmail' : 'googleFail');
        }

        // no WhatsApp number yet (new Google account): the owner needs it to reach the customer, so ask for it first
        if ($me['wa'] === '') {
            return redirect()->to(base_url(($lang === 'en' ? 'en/' : '') . 'akun/profil') . '?lengkapi=1&next=' . rawurlencode($s['next']));
        }

        return redirect()->to(base_url($s['next']));
    }

    private function back(string $lang, string $error): RedirectResponse
    {
        return redirect()->to(base_url(($lang === 'en' ? 'en/' : '') . 'masuk') . ($error !== '' ? '?e=' . $error : ''));
    }
}
