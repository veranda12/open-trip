<?php

namespace App\Libraries;

use RuntimeException;
use Throwable;

/**
 * Midtrans HTTP client (Snap). .env: MIDTRANS_SERVER_KEY (secret, server only), MIDTRANS_CLIENT_KEY (used by snap.js
 * in the browser), MIDTRANS_PRODUCTION (true/false). MIDTRANS_SNAP_URL / MIDTRANS_API_URL only to point tests at a mock.
 * Server key permissions needed: Snap Checkout = Write, Core API = Read (transaction status).
 */
class Midtrans
{
    public static function ready(): bool
    {
        return self::serverKey() !== '' && self::clientKey() !== '';
    }

    public static function production(): bool
    {
        return filter_var(env('MIDTRANS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function clientKey(): string
    {
        return trim((string) env('MIDTRANS_CLIENT_KEY', ''));
    }

    private static function serverKey(): string
    {
        return trim((string) env('MIDTRANS_SERVER_KEY', ''));
    }

    private static function snapBase(): string
    {
        return rtrim((string) env('MIDTRANS_SNAP_URL', self::production() ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com'), '/');
    }

    /** snap.js for the payment popup (the browser loads it only when the customer pays). */
    public static function snapJs(): string
    {
        return self::snapBase() . '/snap/snap.js';
    }

    /**
     * New Snap transaction. Returns ['token' => ..., 'redirect_url' => ...].
     *
     * @throws RuntimeException when Midtrans refuses or cannot be reached (message is for the log, not the customer)
     */
    public function createSnap(array $payload): array
    {
        [$code, $json] = $this->call('POST', self::snapBase() . '/snap/v1/transactions', $payload);
        if ($code !== 201 || empty($json['token'])) {
            throw new RuntimeException('Snap ' . $code . ': ' . implode('; ', (array) ($json['error_messages'] ?? $json['error'] ?? 'tanpa pesan')));
        }

        return $json;
    }

    /**
     * Transaction status straight from Midtrans (the only source the site trusts for "paid"). Null if Midtrans has no
     * transaction with this order id yet (customer opened Snap but did not choose a method).
     *
     * @throws RuntimeException
     */
    public function status(string $orderId): ?array
    {
        $base = rtrim((string) env('MIDTRANS_API_URL', self::production() ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com'), '/');
        [$code, $json] = $this->call('GET', $base . '/v2/' . rawurlencode($orderId) . '/status');
        $sc = (string) ($json['status_code'] ?? '');
        if ($code === 404 || $sc === '404') {
            return null;
        }
        if ($code !== 200 || ! in_array($sc, ['200', '201', '202', '407'], true)) {
            throw new RuntimeException('Status ' . $code . '/' . $sc . ': ' . ($json['status_message'] ?? $json['error'] ?? 'tanpa pesan'));
        }

        return $json;
    }

    /** @return array{0:int,1:array} */
    private function call(string $method, string $url, ?array $body = null): array
    {
        if (! self::ready()) {
            throw new RuntimeException('MIDTRANS_SERVER_KEY / MIDTRANS_CLIENT_KEY belum diisi di .env.');
        }
        $opt = ['auth' => [self::serverKey(), ''], 'timeout' => 15, 'connect_timeout' => 5, 'http_errors' => false,
            'headers' => ['Accept' => 'application/json']];
        if ($body !== null) {
            $opt['json'] = $body;
        }
        try {
            // not shared: a shared client would keep this request's body/auth for the next call
            $res = \Config\Services::curlrequest([], null, null, false)->request($method, $url, $opt);
        } catch (Throwable $e) {
            throw new RuntimeException('Midtrans tidak bisa dihubungi: ' . $e->getMessage());
        }
        $json = json_decode($res->getBody(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }
}
