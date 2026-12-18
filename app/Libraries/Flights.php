<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Group flights of a departure (leg "go" on the departure date, "back" on the last trip day unless the owner sets
 * another date). The owner only types the flight number; the schedule comes from AirLabs once, and the live status is
 * polled by `php spark flights:status` (cron every 15 minutes) only in the hours before departure.
 *
 * AirLabs /flight returns the single closest flight of a number, not a chosen date. For a future date we take the
 * clock times of that closest flight (regular schedule); once the flight of our date is the closest one, the status
 * check overwrites them with the real data.
 *
 * Times: dep_time/arr_time/est_dep are local airport time (as printed on tickets), dep_utc drives the polling.
 */
class Flights
{
    public const LEGS = ['go', 'back'];

    /** Minutes before the (estimated) departure at which the status is checked: at most 9 calls per flight. */
    private const CHECKS = [540, 360, 240, 180, 120, 60, 30, 0, -45];

    /** No more checks once the flight left, landed or was cancelled. */
    private const DONE = ['active', 'landed', 'cancelled'];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** "ga 874" / "GA-874" → "GA874"; '' when empty. Throws on something that is not a flight number. */
    public static function number(string $s, string $label): string
    {
        $no = strtoupper(preg_replace('/[\s-]+/', '', $s));
        if ($no !== '' && ! preg_match('/^[A-Z0-9]{2}\d{1,4}[A-Z]?$/', $no)) {
            throw new TripException("Nomor penerbangan {$label} tidak valid. Contoh: GA874.");
        }

        return $no;
    }

    /** @return array<string, array{go: ?array, back: ?array}> flights per departure id */
    public function forDepartures(array $depIds): array
    {
        if (! $depIds) {
            return [];
        }
        $out = [];
        foreach ($this->db->table('flights')->whereIn('departure_id', $depIds)->get()->getResultArray() as $r) {
            $out[$r['departure_id']][$r['leg']] = self::out($r);
        }

        return $out;
    }

    private static function out(array $r): array
    {
        $hm = static fn ($v) => $v ? substr($v, 0, 16) : null;

        return [
            'no' => $r['flight_no'], 'date' => $r['date'], 'from' => $r['dep_iata'], 'to' => $r['arr_iata'],
            'dep' => $hm($r['dep_time']), 'arr' => $hm($r['arr_time']), 'estDep' => $hm($r['est_dep']),
            'delay' => $r['delay_min'] === null ? null : (int) $r['delay_min'], 'status' => $r['status'],
            'terminal' => $r['terminal'], 'gate' => $r['gate'], 'checkedAt' => $r['checked_at'], 'note' => $r['note'],
        ];
    }

    /** Owner saved a departure: keep the row if number and date are unchanged, otherwise start over (schedule fetched again). */
    public function save(string $depId, string $leg, string $no, string $date): void
    {
        $old = $this->db->table('flights')->where('departure_id', $depId)->where('leg', $leg)->get()->getRowArray();
        if ($no === '') {
            if ($old) {
                $this->db->table('flights')->where('departure_id', $depId)->where('leg', $leg)->delete();
            }

            return;
        }
        if ($old && $old['flight_no'] === $no && $old['date'] === $date) {
            return;
        }
        $this->db->table('flights')->where('departure_id', $depId)->where('leg', $leg)->delete();
        $this->db->table('flights')->insert(['departure_id' => $depId, 'leg' => $leg, 'flight_no' => $no, 'date' => $date]);
    }

    /** Fetches the schedule of flights of this package that do not have one yet (one AirLabs call each). */
    public function lookupMissing(string $packageId): void
    {
        $rows = $this->db->table('flights f')->select('f.*')->join('departures d', 'd.id = f.departure_id')
            ->where('d.package_id', $packageId)->where('f.looked_up_at IS NULL')->where('f.date >=', date('Y-m-d'))
            ->orderBy('f.date')->get()->getResultArray();
        $api = new AirLabs($this->db);
        foreach ($rows as $r) {
            try {
                $f = $api->flight($r['flight_no'], AirLabs::dailyLimit());
            } catch (RuntimeException $e) {
                $this->update($r, ['note' => $e->getMessage()]);
                if ($e->getCode() === AirLabs::QUOTA) {
                    break;
                }

                continue;
            }
            if (! $f || empty($f['dep_time'])) {
                $this->update($r, ['note' => $f ? 'AirLabs belum punya jam untuk penerbangan ini.' : 'Nomor penerbangan tidak ditemukan di AirLabs.']);

                continue;
            }
            $this->update($r, $this->schedule($r, $f) + ['looked_up_at' => date('Y-m-d H:i:s'), 'note' => '']);
        }
    }

    /**
     * Cron: checks flights whose (estimated) departure is within the next 9 hours, at the CHECKS moments only,
     * nearest departure first, until today's status quota is used.
     *
     * @return array{checked:int, delayed:int, skipped:int} skipped = due but no quota left
     */
    public function updateStatuses(): array
    {
        $now  = time();
        $rows = $this->db->table('flights')->where('dep_utc IS NOT NULL')
            ->where('dep_utc >=', gmdate('Y-m-d H:i:s', $now - 12 * 3600))->where('dep_utc <=', gmdate('Y-m-d H:i:s', $now + 10 * 3600))
            ->whereNotIn('status', self::DONE)->get()->getResultArray();
        $due = [];
        foreach ($rows as $r) {
            $eff = strtotime($r['dep_utc'] . ' UTC') + 60 * (int) $r['delay_min'];
            $slot = null;
            foreach (self::CHECKS as $m) {
                if ($eff - $m * 60 <= $now) {
                    $slot = $eff - $m * 60;
                }
            }
            if ($slot === null || $eff + 3 * 3600 < $now || ($r['checked_at'] && strtotime($r['checked_at']) >= $slot)) {
                continue;
            }
            $due[] = $r + ['eff' => $eff];
        }
        usort($due, static fn ($a, $b) => $a['eff'] <=> $b['eff']);

        $api   = new AirLabs($this->db);
        $stats = ['checked' => 0, 'delayed' => 0, 'skipped' => 0];
        foreach ($due as $i => $r) {
            unset($r['eff']);
            try {
                $f = $api->flight($r['flight_no'], AirLabs::statusLimit());
            } catch (RuntimeException $e) {
                if ($e->getCode() === AirLabs::QUOTA) {
                    $stats['skipped'] = count($due) - $i;
                    log_message('warning', '[flights] status quota used up, {n} checks skipped', ['n' => $stats['skipped']]);

                    break;
                }
                $this->update($r, ['note' => $e->getMessage(), 'checked_at' => date('Y-m-d H:i:s')]);

                continue;
            }
            $stats['checked']++;
            if (! $f || substr((string) ($f['dep_time'] ?? ''), 0, 10) !== $r['date']) {
                $this->update($r, ['note' => 'Status hari itu belum tersedia di AirLabs.', 'checked_at' => date('Y-m-d H:i:s')]);

                continue;
            }
            $data = $this->schedule($r, $f) + ['checked_at' => date('Y-m-d H:i:s'), 'note' => ''];
            if (($data['delay_min'] ?? 0) > 0 && (int) $r['delay_min'] !== $data['delay_min']) {
                $stats['delayed']++;
                log_message('info', '[flights] {no} {date} delay {m} min', ['no' => $r['flight_no'], 'date' => $r['date'], 'm' => $data['delay_min']]);
            }
            $this->update($r, $data);
        }

        return $stats;
    }

    /** Row values from an AirLabs flight: clock times moved to our date, plus live status when it is the flight of our date. */
    private function schedule(array $r, array $f): array
    {
        $dep     = substr($f['dep_time'], 0, 16);
        $sameDay = substr($dep, 0, 10) === $r['date'];
        $depAt   = $r['date'] . ' ' . substr($dep, 11, 5) . ':00';
        $arrAt   = null;
        if (! empty($f['arr_time'])) {
            $days  = (int) round((strtotime(substr($f['arr_time'], 0, 10) . ' UTC') - strtotime(substr($dep, 0, 10) . ' UTC')) / 86400);
            $arrAt = gmdate('Y-m-d', strtotime($r['date'] . ' UTC') + $days * 86400) . ' ' . substr($f['arr_time'], 11, 5) . ':00';
        }
        // Airport UTC offset from the pair local/UTC; without it (not in every plan) assume WIB until a later check knows better.
        $known  = ! empty($f['dep_time_utc']);
        $offset = $known ? strtotime($dep . ' UTC') - strtotime(substr($f['dep_time_utc'], 0, 16) . ' UTC') : 7 * 3600;
        if (! $known && $r['dep_utc'] !== null && ! $r['utc_guessed']) {
            $offset = strtotime(($r['dep_time'] ?? $depAt) . ' UTC') - strtotime($r['dep_utc'] . ' UTC');
            $known  = true;
        }
        $data = [
            'dep_iata' => (string) ($f['dep_iata'] ?? ''), 'arr_iata' => (string) ($f['arr_iata'] ?? ''),
            'dep_time' => $depAt, 'arr_time' => $arrAt, 'dep_utc' => gmdate('Y-m-d H:i:s', strtotime($depAt . ' UTC') - $offset),
            'utc_guessed' => $known ? 0 : 1,
        ];
        if (! $sameDay) {
            return $data;
        }

        $status = ['scheduled' => 'scheduled', 'en-route' => 'active', 'active' => 'active', 'landed' => 'landed', 'cancelled' => 'cancelled'][$f['status'] ?? ''] ?? '';
        $delay  = $f['dep_delayed'] ?? $f['delayed'] ?? null;
        $delay  = is_numeric($delay) ? max(0, (int) $delay) : null;
        $est    = ! empty($f['dep_estimated']) ? substr($f['dep_estimated'], 0, 16) . ':00' : null;
        if ($est === null && $delay) {
            $est = gmdate('Y-m-d H:i:s', strtotime($depAt . ' UTC') + $delay * 60);
        } elseif ($est !== null && $delay === null) {
            $delay = max(0, (int) round((strtotime($est . ' UTC') - strtotime($depAt . ' UTC')) / 60));
        }

        return $data + [
            'status' => $status, 'delay_min' => $delay, 'est_dep' => $delay ? $est : null,
            'terminal' => mb_substr((string) ($f['dep_terminal'] ?? ''), 0, 10), 'gate' => mb_substr((string) ($f['dep_gate'] ?? ''), 0, 10),
        ];
    }

    private function update(array $r, array $data): void
    {
        $this->db->table('flights')->where('departure_id', $r['departure_id'])->where('leg', $r['leg'])->update($data);
    }
}
