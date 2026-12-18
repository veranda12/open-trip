<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

/**
 * AirLabs API (https://airlabs.co/docs/) with a hard daily cap on calls, counted in api_calls before every request.
 * .env: AIRLABS_KEY, optional AIRLABS_DAILY_LIMIT (default 30), AIRLABS_STATUS_LIMIT (default 25: status checks
 * stop there so the rest stays free for schedule lookups by the owner), AIRLABS_URL (for a test server).
 */
class AirLabs
{
    public const QUOTA = 429; // exception code: today's cap reached

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public static function hasKey(): bool
    {
        return trim((string) env('AIRLABS_KEY', '')) !== '';
    }

    public static function dailyLimit(): int
    {
        return max(0, (int) env('AIRLABS_DAILY_LIMIT', 30));
    }

    public static function statusLimit(): int
    {
        return min(self::dailyLimit(), max(0, (int) env('AIRLABS_STATUS_LIMIT', 25)));
    }

    /** Calls made today (server timezone). */
    public function usedToday(): int
    {
        return (int) ($this->db->table('api_calls')->where('day', date('Y-m-d'))->get()->getRow()->n ?? 0);
    }

    /** Takes one call from today's quota if fewer than $limit were used. Atomic, so parallel requests cannot pass the cap. */
    private function reserve(int $limit): bool
    {
        $day = date('Y-m-d');
        $this->db->query('INSERT IGNORE INTO api_calls (day, n) VALUES (?, 0)', [$day]);
        $this->db->query('UPDATE api_calls SET n = n + 1 WHERE day = ? AND n < ?', [$day, $limit]);

        return $this->db->affectedRows() === 1;
    }

    /**
     * The one closest (live, scheduled or landed) flight with this IATA number, or null if AirLabs has none.
     * $limit: today's call cap for this kind of call (dailyLimit() or statusLimit()).
     *
     * @throws RuntimeException with a message for the owner (no key, quota used up, API error)
     */
    public function flight(string $flightNo, int $limit): ?array
    {
        if (! self::hasKey()) {
            throw new RuntimeException('API key AirLabs belum diatur (AIRLABS_KEY di .env).');
        }
        if (! $this->reserve($limit)) {
            throw new RuntimeException("Kuota harian AirLabs ({$limit} request) sudah terpakai. Dicoba lagi besok.", self::QUOTA);
        }
        $url = rtrim((string) env('AIRLABS_URL', 'https://airlabs.co/api/v9/'), '/') . '/flight';
        try {
            $res = service('curlrequest')->get($url, [
                'query'       => ['flight_iata' => $flightNo, 'api_key' => trim((string) env('AIRLABS_KEY'))],
                'timeout'     => 10,
                'http_errors' => false,
            ]);
            $json = json_decode($res->getBody(), true);
        } catch (Throwable $e) {
            log_message('error', '[airlabs] {msg}', ['msg' => $e->getMessage()]);

            throw new RuntimeException('AirLabs tidak bisa dihubungi. Coba lagi nanti.');
        }
        if (! is_array($json)) {
            throw new RuntimeException('Jawaban AirLabs tidak bisa dibaca.');
        }
        if (isset($json['error'])) {
            $code = (string) ($json['error']['code'] ?? '');
            log_message('warning', '[airlabs] {no}: {code} {msg}', ['no' => $flightNo, 'code' => $code, 'msg' => $json['error']['message'] ?? '']);
            if ($code === 'not_found') {
                return null;
            }

            throw new RuntimeException(match ($code) {
                'unknown_api_key', 'expired_api_key' => 'API key AirLabs tidak valid atau sudah kedaluwarsa.',
                'minute_limit_exceeded', 'hour_limit_exceeded', 'month_limit_exceeded' => 'Batas pemakaian akun AirLabs sudah tercapai.',
                default => 'AirLabs menolak permintaan (' . ($code ?: 'tanpa kode') . ').',
            });
        }
        $r = $json['response'] ?? null;
        if (is_array($r) && array_is_list($r)) {
            $r = $r[0] ?? null;
        }

        return is_array($r) && ! empty($r['flight_iata']) ? $r : null;
    }
}
