<?php

use App\Libraries\PrivateTrip;
use PHPUnit\Framework\TestCase;

/**
 * Private trip rules on the server (app/Libraries/PrivateTrip.php). The cases are shared with tests/js/privatetrip.test.mjs,
 * which runs them against public/js/privatetrip.js, so the form and the server never disagree.
 *
 * @internal
 */
final class PrivateTripTest extends TestCase
{
    private static array $fx;

    public static function setUpBeforeClass(): void
    {
        self::$fx = json_decode(file_get_contents(dirname(__DIR__, 2) . '/tests/_support/fixtures/private-trip-cases.json'), true);
    }

    private static function pkg(array $c): array
    {
        $p            = ($c['pkgOverride'] ?? []) + self::$fx['pkg'];
        $p['private'] = PrivateTrip::cfg(($c['override'] ?? []) + self::$fx['pkg']['private']);

        return $p;
    }

    public function testRules(): void
    {
        foreach (self::$fx['cases'] as $c) {
            $keys = array_column(PrivateTrip::check(self::pkg($c), $c['plan'], self::$fx['today'], self::$fx['busy'])['errors'], 'key');
            sort($keys);
            $this->assertSame($c['errors'], $keys, $c['name']);
        }
    }

    public function testQuotes(): void
    {
        foreach (self::$fx['quotes'] as $q) {
            $got = PrivateTrip::quote(self::pkg($q), $q['plan']);
            foreach ($q['expect'] as $k => $v) {
                $this->assertSame($v, $got[$k], $q['name'] . ': ' . $k);
            }
        }
    }

    public function testCardPrice(): void
    {
        $this->assertSame(16_500_000, PrivateTrip::fromPrice(self::pkg([])));
    }

    public function testLeadErrorNamesEarliestDate(): void
    {
        $e = PrivateTrip::check(self::pkg([]), ['date' => '2027-01-12', 'pax' => 2, 'ticketMode' => 'owner'], self::$fx['today'])['errors'][0];
        $this->assertSame(['key' => 'pvDateLead', 'args' => ['2027-01-24']], $e);
    }

    public function testSettingsAreCleaned(): void
    {
        $c = PrivateTrip::cfg(['enabled' => 1, 'minPax' => 8, 'maxPax' => 3, 'leadDays' => -5, 'groups' => 99,
            'blackout' => [['from' => '2027-05-01', 'to' => '2027-04-01'], ['from' => '2027-06-01'], ['from' => 'x']]]);
        $this->assertTrue($c['enabled']);
        $this->assertSame(8, $c['maxPax']); // never below the minimum
        $this->assertSame(0, $c['leadDays']);
        $this->assertSame(PrivateTrip::MAX_GROUPS, $c['groups']);
        $this->assertSame([['from' => '2027-06-01', 'to' => '2027-06-01']], $c['blackout']);
        $this->assertFalse(PrivateTrip::cfg(null)['enabled']);
    }
}
