<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Owner API guard. Needs a logged-in session and the X-Requested-With header that store.js sends;
 * a plain cross-site form cannot set that header, and the session cookie is SameSite=Lax.
 */
class OwnerAuth implements FilterInterface
{
    private const IDLE = 30 * 60;
    private const MAX  = 8 * 3600;

    public function before(RequestInterface $request, $arguments = null)
    {
        if ($request->getHeaderLine('X-Requested-With') === '') {
            return service('response')->setStatusCode(400)->setJSON(['message' => 'Permintaan tidak valid.']);
        }
        if (! session('owner_id')) {
            return service('response')->setStatusCode(401)->setJSON(['message' => 'Silakan masuk dulu.']);
        }
        // an unattended panel signs itself out: 30 minutes without a request, or 8 hours since the password was entered
        $now = time();
        if ($now - (int) session('owner_seen') > self::IDLE || $now - (int) session('owner_at') > self::MAX) {
            session()->destroy();

            return service('response')->setStatusCode(401)->setJSON(['message' => 'Sesi berakhir. Silakan masuk lagi.']);
        }
        session()->set('owner_seen', $now);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
