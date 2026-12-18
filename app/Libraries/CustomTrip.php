<?php

namespace App\Libraries;

/**
 * Custom trip rules, checked on the server. Same rules and same error keys as public/js/customtrip.js, which blocks wrong
 * choices in the browser while the customer builds the trip. Pure PHP (no database, no framework), so it can be tested alone.
 *
 * $c (one country, as Trips::customCountries() gives it):
 *   id, name, ticketPrice, minDays, maxDays, minPax, leadDays, maxHoursDay, maxSpotsDay, longLegHours,
 *   longLegMode ('travel' | 'block'), travelDaySpots, twoRegionDays (0 = always one region),
 *   regions [{id, name}], cities [{id, regionId, name, intlAirport, airport, dayPrice}], spots [{id, cityId, name, hours, price}],
 *   legs [{a, b, hours, price, mode}]
 * $plan: days [{cityId, spotIds}], pax, date ('Y-m-d' or '')
 * Errors: [{day: index|null, key, args}], key = a text in app/Language/<lang>/Site.php.
 */
final class CustomTrip
{
    public const MAX_PAX = 60;
    private const EPS    = 1e-6;

    private static function r1(float $n): float
    {
        return round($n, 1);
    }

    private static function index(array $c): array
    {
        return [
            'region' => array_column($c['regions'], null, 'id'),
            'city'   => array_column($c['cities'], null, 'id'),
            'spot'   => array_column($c['spots'], null, 'id'),
        ];
    }

    /** Travel between two cities as the owner set it (either direction), or null. */
    public static function leg(array $c, string $a, string $b): ?array
    {
        foreach ($c['legs'] as $l) {
            if (($l['a'] === $a && $l['b'] === $b) || ($l['a'] === $b && $l['b'] === $a)) {
                return $l;
            }
        }

        return null;
    }

    public static function regionsAllowed(array $c, int $days): int
    {
        return $c['twoRegionDays'] > 0 && $days >= $c['twoRegionDays'] ? 2 : 1;
    }

    public static function earliestDate(array $c, string $today): string
    {
        return date('Y-m-d', strtotime($today . ' +' . max(0, (int) $c['leadDays']) . ' days'));
    }

    private static function validDate(string $s): bool
    {
        $d = \DateTime::createFromFormat('!Y-m-d', $s);

        return $d && $d->format('Y-m-d') === $s;
    }

    /** @return array{errors: list<array{day: int|null, key: string, args: list<mixed>}>, days: list<array>} */
    public static function check(array $c, array $plan, string $today): array
    {
        $I      = self::index($c);
        $errors = [];
        $err    = static function (?int $day, string $key, ...$args) use (&$errors): void {
            $errors[] = ['day' => $day, 'key' => $key, 'args' => $args];
        };
        $planDays = array_values($plan['days'] ?? []);
        $n        = count($planDays);
        $pax      = (int) ($plan['pax'] ?? 0);
        $date     = (string) ($plan['date'] ?? '');

        if ($n < $c['minDays'] || $n > $c['maxDays']) {
            $err(null, 'ctDaysRange', $c['minDays'], $c['maxDays']);
        }
        if ($pax < $c['minPax'] || $pax > self::MAX_PAX) {
            $err(null, 'ctPaxRange', $c['minPax'], self::MAX_PAX);
        }
        if ($date === '') {
            $err(null, 'ctDateNeed');
        } elseif (! self::validDate($date)) {
            $err(null, 'badDate');
        } elseif ($date < self::earliestDate($c, $today)) {
            $err(null, 'ctDateLead', $c['leadDays']);
        }

        $seen = [];
        $days = [];
        foreach ($planDays as $i => $d) {
            $city = $I['city'][(string) ($d['cityId'] ?? '')] ?? null;
            $out  = ['city' => $city, 'region' => $city ? ($I['region'][$city['regionId']] ?? null) : null, 'leg' => null, 'legHours' => 0.0,
                'travelDay' => false, 'maxSpots' => $c['maxSpotsDay'], 'spots' => [], 'spotHours' => 0.0, 'freeHours' => (float) $c['maxHoursDay']];
            if (! $city) {
                $err($i, 'ctDayNoCity', $i + 1);
                $days[] = $out;

                continue;
            }
            if ($i === 0 && ! $city['intlAirport']) {
                $err($i, 'ctFirstAirport', $city['name']);
            }
            if ($i === $n - 1 && ! $city['intlAirport']) {
                $err($i, 'ctLastAirport', $city['name']);
            }
            $prev = $i > 0 ? ($I['city'][(string) ($planDays[$i - 1]['cityId'] ?? '')] ?? null) : null;
            if ($prev && $prev['id'] !== $city['id']) {
                $l = self::leg($c, $prev['id'], $city['id']);
                if (! $l) {
                    $err($i, 'ctNoLeg', $prev['name'], $city['name']);
                } elseif ($l['hours'] > $c['longLegHours'] + self::EPS && $c['longLegMode'] === 'block') {
                    $err($i, 'ctLegBlocked', $prev['name'], $city['name'], self::r1($l['hours']));
                } else {
                    $out['leg']      = ['from' => $prev] + $l;
                    $out['legHours'] = (float) $l['hours'];
                    if ($l['hours'] > $c['longLegHours'] + self::EPS) {
                        $out['travelDay'] = true;
                        $out['maxSpots']  = min($c['maxSpotsDay'], $c['travelDaySpots']);
                    }
                }
            }
            $out['freeHours'] = max(0.0, self::r1($c['maxHoursDay'] - $out['legHours']));

            foreach (array_values(array_unique(array_map('strval', (array) ($d['spotIds'] ?? [])))) as $id) {
                $s = $I['spot'][$id] ?? null;
                if (! $s || $s['cityId'] !== $city['id']) {
                    $err($i, 'ctSpotWrongCity', $i + 1, $city['name']);

                    continue;
                }
                if (isset($seen[$id])) {
                    $err($i, 'ctSpotTwice', $s['name'], $seen[$id] + 1);

                    continue;
                }
                $seen[$id]         = $i;
                $out['spots'][]    = $s;
                $out['spotHours']  = self::r1($out['spotHours'] + $s['hours']);
            }
            if (count($out['spots']) > $out['maxSpots']) {
                $err($i, $out['travelDay'] ? 'ctTravelDaySpots' : 'ctSpotsMax', $i + 1, $out['maxSpots'], $out['leg']['from']['name'] ?? '', self::r1($out['legHours']));
            }
            if ($out['spots'] && $out['legHours'] + $out['spotHours'] > $c['maxHoursDay'] + self::EPS) {
                $err($i, 'ctHoursMax', $i + 1, self::r1($out['legHours'] + $out['spotHours']), $c['maxHoursDay']);
            }
            $days[] = $out;
        }

        $used = [];
        foreach ($days as $d) {
            if ($d['region']) {
                $used[$d['region']['id']] = $d['region']['name'];
            }
        }
        $allowed = self::regionsAllowed($c, $n);
        if (count($used) > $allowed) {
            $names = implode(', ', $used);
            if ($allowed === 2) {
                $err(null, 'ctTwoRegions', $names);
            } elseif ($c['twoRegionDays'] > 0) {
                $err(null, 'ctOneRegionShort', $c['twoRegionDays'], $names);
            } else {
                $err(null, 'ctOneRegion', $names);
            }
        }

        return ['errors' => $errors, 'days' => $days];
    }

    /** Estimate per person and for the group (same as quote() in customtrip.js). */
    public static function quote(array $c, array $plan, string $ticketMode): array
    {
        $I     = self::index($c);
        $days  = array_values($plan['days'] ?? []);
        $stay  = $spots = $legs = 0;
        foreach ($days as $i => $d) {
            $city = $I['city'][(string) ($d['cityId'] ?? '')] ?? null;
            if (! $city) {
                continue;
            }
            $stay += (int) $city['dayPrice'];
            foreach (array_unique(array_map('strval', (array) ($d['spotIds'] ?? []))) as $id) {
                $s = $I['spot'][$id] ?? null;
                if ($s && $s['cityId'] === $city['id']) {
                    $spots += (int) $s['price'];
                }
            }
            $prev = $i > 0 ? (string) ($days[$i - 1]['cityId'] ?? '') : '';
            if ($prev !== '' && $prev !== $city['id'] && ($l = self::leg($c, $prev, $city['id']))) {
                $legs += (int) $l['price'];
            }
        }
        $pax        = (int) ($plan['pax'] ?? 0);
        $landUnit   = $stay + $spots + $legs;
        $ticketUnit = (int) $c['ticketPrice'];
        $land       = $landUnit * $pax;
        $tickets    = $ticketMode === 'self' ? 0 : $ticketUnit * $pax;

        return ['pax' => $pax, 'days' => count($days), 'stayUnit' => $stay, 'spotsUnit' => $spots, 'legsUnit' => $legs, 'landUnit' => $landUnit,
            'ticketUnit' => $ticketUnit, 'land' => $land, 'tickets' => $tickets, 'total' => $land + $tickets, 'ticketMode' => $ticketMode];
    }

    /** What a booking keeps of the plan: names and numbers as they were, so later edits by the owner do not change it. */
    public static function snapshot(array $checked): array
    {
        return array_map(static fn ($d) => [
            'cityId' => $d['city']['id'], 'city' => $d['city']['name'], 'region' => $d['region']['name'] ?? '',
            'leg' => $d['leg'] ? ['from' => $d['leg']['from']['name'], 'hours' => (float) $d['leg']['hours'], 'mode' => (string) ($d['leg']['mode'] ?? '')] : null,
            'travelDay' => $d['travelDay'],
            'spots' => array_map(static fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'hours' => (float) $s['hours']], $d['spots']),
        ], $checked['days']);
    }
}
