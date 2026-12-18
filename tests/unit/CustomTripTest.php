<?php

use App\Libraries\CustomTrip;
use PHPUnit\Framework\TestCase;

/**
 * Custom trip rules on the server (app/Libraries/CustomTrip.php). The cases are shared with tests/js/customtrip.test.mjs,
 * which runs them against public/js/customtrip.js, so the builder and the server never disagree.
 *
 * @internal
 */
final class CustomTripTest extends TestCase
{
    private static array $data;
    private static array $fx;

    public static function setUpBeforeClass(): void
    {
        $root       = dirname(__DIR__, 2) . '/';
        self::$data = json_decode(file_get_contents($root . 'app/Database/Seeds/custom-trip-data.json'), true);
        self::$fx   = json_decode(file_get_contents($root . 'tests/_support/fixtures/custom-trip-cases.json'), true);
    }

    private static function country(string $id, array $ov = []): array
    {
        foreach (self::$data['countries'] as $c) {
            if ($c['id'] === $id) {
                return $ov + $c;
            }
        }
        throw new RuntimeException('no country ' . $id);
    }

    public function testRules(): void
    {
        foreach (self::$fx['cases'] as $c) {
            $keys = array_column(CustomTrip::check(self::country($c['country'], $c['override']), $c['plan'], self::$fx['today'])['errors'], 'key');
            sort($keys);
            $this->assertSame($c['errors'], $keys, $c['name']);
        }
    }

    public function testQuote(): void
    {
        foreach (self::$fx['quotes'] as $q) {
            $got = CustomTrip::quote(self::country($q['country']), $q['plan'], $q['ticketMode']);
            foreach ($q['expect'] as $k => $v) {
                $this->assertSame($v, $got[$k], $q['name'] . ' ' . $k);
            }
        }
    }

    public function testSnapshotKeepsNames(): void
    {
        $plan = self::$fx['quotes'][1]['plan'];
        $snap = CustomTrip::snapshot(CustomTrip::check(self::country('cn'), $plan, self::$fx['today']));
        $this->assertSame('Shanghai', $snap[3]['city']);
        $this->assertSame('Beijing', $snap[3]['leg']['from']);
        $this->assertTrue($snap[3]['travelDay']);
        $this->assertSame('Taman Yu', $snap[3]['spots'][0]['name']);
    }
}
