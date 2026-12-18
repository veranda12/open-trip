<?php

namespace App\Libraries;

/**
 * Private trip made from an existing package: the same itinerary, only for one group, on a date the customer picks.
 * Same rules and same error keys as public/js/privatetrip.js (the form on the package page checks them first), tested
 * against one shared fixture. Pure PHP (no database), so it can be tested alone.
 *
 * $pkg:  days, landPrice, ticketPrice, allowSelfTicket, private (see cfg())
 * $plan: date ('Y-m-d' or ''), pax, ticketMode ('owner' | 'self')
 * $busy: date ranges already taken by approved private groups of this package: [{from, to}]
 * Errors: [{key, args}], key = a text in app/Language/<lang>/Site.php.
 */
final class PrivateTrip
{
    public const MAX_PAX    = 50;
    public const MAX_GROUPS = 20;
    public const MAX_BLOCKS = 60;

    /**
     * The owner's private settings of a package, with defaults and limits.
     * enabled, minPax, maxPax, price (per person land price, 0 = the package's own), strike (crossed-out price, 0 = none),
     * surcharge (once per group), leadDays (earliest start counted from today), groups (private groups that may travel
     * at the same time, 0 = no limit), blackout [{from, to}] (dates the owner does not take private groups).
     */
    public static function cfg($raw): array
    {
        $r   = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $int = static fn ($k, $min, $max, $def) => isset($r[$k]) && is_numeric($r[$k]) ? max($min, min($max, (int) $r[$k])) : $def;
        $min = $int('minPax', 1, self::MAX_PAX, 2);
        $out = [
            'enabled' => ! empty($r['enabled']), 'minPax' => $min, 'maxPax' => max($min, $int('maxPax', 1, self::MAX_PAX, 15)),
            'price' => $int('price', 0, 1_000_000_000, 0), 'strike' => $int('strike', 0, 1_000_000_000, 0),
            'surcharge' => $int('surcharge', 0, 1_000_000_000, 0), 'leadDays' => $int('leadDays', 0, 365, 14),
            'groups' => $int('groups', 0, self::MAX_GROUPS, 1), 'blackout' => [],
        ];
        foreach (array_slice((array) ($r['blackout'] ?? []), 0, self::MAX_BLOCKS) as $b) {
            $from = (string) ($b['from'] ?? '');
            $to   = (string) ($b['to'] ?? '') ?: $from;
            if (self::validDate($from) && self::validDate($to) && $to >= $from) {
                $out['blackout'][] = ['from' => $from, 'to' => $to];
            }
        }

        return $out;
    }

    public static function validDate(string $s): bool
    {
        $d = \DateTime::createFromFormat('!Y-m-d', $s);

        return $d !== false && $d->format('Y-m-d') === $s;
    }

    public static function addDays(string $iso, int $n): string
    {
        return (new \DateTimeImmutable($iso . ' 00:00:00', new \DateTimeZone('UTC')))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
    }

    public static function earliestDate(array $pkg, string $today): string
    {
        return self::addDays($today, $pkg['private']['leadDays']);
    }

    /** Last day of a trip that starts on $date. */
    public static function endDate(array $pkg, string $date): string
    {
        return self::addDays($date, max(1, (int) $pkg['days']) - 1);
    }

    /** Land price per person: the private price, else the package's own. */
    public static function landUnit(array $pkg): int
    {
        return $pkg['private']['price'] > 0 ? $pkg['private']['price'] : (int) $pkg['landPrice'];
    }

    /** Per person price shown on cards, with the flight ticket bought by us. */
    public static function fromPrice(array $pkg): int
    {
        return self::landUnit($pkg) + (int) $pkg['ticketPrice'];
    }

    /** Approved groups whose trip overlaps the days of a trip starting on $date. */
    public static function taken(array $pkg, string $date, array $busy): int
    {
        $end = self::endDate($pkg, $date);

        return count(array_filter($busy, static fn ($b) => $b['from'] <= $end && $b['to'] >= $date));
    }

    public static function check(array $pkg, array $plan, string $today, array $busy = []): array
    {
        $c    = $pkg['private'];
        $errs = [];
        $err  = static function (string $key, array $args = []) use (&$errs) { $errs[] = ['key' => $key, 'args' => $args]; };
        if (! $c['enabled']) {
            $err('pvOff');

            return ['errors' => $errs, 'end' => null];
        }
        $pax = $plan['pax'] ?? null;
        if (! is_int($pax) && ! (is_string($pax) && ctype_digit($pax)) || (int) $pax < $c['minPax'] || (int) $pax > $c['maxPax']) {
            $err('pvPaxRange', [$c['minPax'], $c['maxPax']]);
        }
        if (($plan['ticketMode'] ?? 'owner') === 'self' && empty($pkg['allowSelfTicket'])) {
            $err('noSelfTicket');
        }
        $date = (string) ($plan['date'] ?? '');
        $end  = null;
        if ($date === '') {
            $err('pvDateNeed');
        } elseif (! self::validDate($date)) {
            $err('badDate');
        } elseif ($date < self::earliestDate($pkg, $today)) {
            $err('pvDateLead', [self::earliestDate($pkg, $today)]);
        } else {
            $end = self::endDate($pkg, $date);
            foreach ($c['blackout'] as $b) {
                if ($b['from'] <= $end && $b['to'] >= $date) {
                    $err('pvBlackout', [$b['from'], $b['to']]);
                    break;
                }
            }
            if ($c['groups'] > 0 && self::taken($pkg, $date, $busy) >= $c['groups']) {
                $err('pvFull');
            }
        }

        return ['errors' => $errs, 'end' => $end];
    }

    /** Estimate for the group. The owner sends the final price when approving. */
    public static function quote(array $pkg, array $plan): array
    {
        $pax     = max(0, (int) ($plan['pax'] ?? 0));
        $mode    = ($plan['ticketMode'] ?? 'owner') === 'self' ? 'self' : 'owner';
        $unit    = self::landUnit($pkg);
        $ticket  = (int) $pkg['ticketPrice'];
        $land    = $unit * $pax;
        $tickets = $mode === 'self' ? 0 : $ticket * $pax;
        $extra   = $pkg['private']['surcharge'];

        return ['private' => true, 'pax' => $pax, 'days' => (int) $pkg['days'], 'landUnit' => $unit, 'land' => $land, 'ticket' => $ticket,
            'tickets' => $tickets, 'surcharge' => $extra, 'ticketMode' => $mode, 'total' => $land + $tickets + $extra];
    }
}
