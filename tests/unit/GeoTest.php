<?php

use App\Libraries\Geo;
use PHPUnit\Framework\TestCase;

/**
 * Parsers of the free world list (app/Libraries/Geo.php), run on small files in the GeoNames and OurAirports formats
 * (tests/_support/fixtures/geo). No database is needed.
 *
 * @internal
 */
final class GeoTest extends TestCase
{
    private static string $dir;

    public static function setUpBeforeClass(): void
    {
        self::$dir = dirname(__DIR__, 2) . '/tests/_support/fixtures/geo/';
    }

    public function testCountries(): void
    {
        $c = Geo::parseCountries(file_get_contents(self::$dir . 'countryInfo.txt'));
        $this->assertSame(['CN', 'KR', 'ID'], array_keys($c));
        $this->assertSame('CHN', $c['CN']['iso3']);
        $this->assertSame('Beijing', $c['CN']['capital']);
        $this->assertSame('AS', $c['KR']['continent']);
        $this->assertNotSame('', $c['KR']['name_id']);
    }

    public function testRegions(): void
    {
        $r = Geo::parseRegions(file_get_contents(self::$dir . 'admin1CodesASCII.txt'));
        $this->assertArrayHasKey('CN.22', $r);
        $this->assertSame('CN', $r['CN.22']['country']);
    }

    public function testCities(): void
    {
        $rows = array_values(array_filter(array_map([Geo::class, 'parseCity'], file(self::$dir . 'cities15000.txt'))));
        $this->assertCount(6, $rows);
        $names = array_column($rows, 'name');
        $this->assertContains('Seoul', $names);
        $this->assertNull(Geo::parseCity("not\ta\tcity"));
        foreach ($rows as $row) {
            $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', $row['country']);
            $this->assertGreaterThanOrEqual(-90, $row['lat']);
            $this->assertLessThanOrEqual(180, $row['lon']);
        }
    }

    public function testAirportsKeepTheBiggestPerTown(): void
    {
        $fh = fopen(self::$dir . 'airports.csv', 'rb');
        $a  = Geo::parseAirports($fh);
        fclose($fh);
        $this->assertSame('PEK', $a['CN|beijing']['iata']);
        $this->assertTrue($a['CN|beijing']['big']);
    }

    public function testDistance(): void
    {
        // Beijing to Shanghai is about 1,070 km in a straight line
        $km = Geo::km(39.9075, 116.39723, 31.22222, 121.45806);
        $this->assertGreaterThan(1000, $km);
        $this->assertLessThan(1150, $km);
        $this->assertSame(0, Geo::km(1.0, 2.0, 1.0, 2.0));
    }
}
