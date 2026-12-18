<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Browser-side protections on every response: no content-type guessing, no framing by other sites (clickjacking on the
 * payment and owner pages), no plugins or foreign <base>, forms only to this site, no camera/microphone/location, and
 * HSTS once the site is served over HTTPS. A script-src policy is left out on purpose: Midtrans Snap and its bank pages
 * load scripts and frames from several hosts, so a tight one has to be tried against a real payment first.
 */
class SecureHeaders implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $h = ['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin', 'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Content-Security-Policy' => "object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'"];
        foreach ($h as $k => $v) {
            if (! $response->hasHeader($k)) {
                $response->setHeader($k, $v);
            }
        }
        if ($request->isSecure() || strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https') {
            $response->setHeader('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
