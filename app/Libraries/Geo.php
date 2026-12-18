<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Free world list of countries, provinces/states and cities for the owner panel (custom trip master data).
 *
 * Sources (both free, no key, downloaded once by `php spark geo:import`, never called while a visitor is on the site):
 * - GeoNames (https://www.geonames.org), licence CC BY 4.0: countryInfo.txt, admin1CodesASCII.txt and cities15000.zip
 *   (every city with 15,000 people or more; cities5000 or cities1000 for more small towns). Credit: "Data kota: GeoNames".
 * - OurAirports (https://ourairports.com/data/), public domain: airports.csv, only used to suggest a city's airport code.
 * Indonesian country names come from PHP intl (ICU), when the intl extension is installed.
 */
final class Geo
{
    public const SOURCES = [
        'countryInfo.txt'      => 'https://download.geonames.org/export/dump/countryInfo.txt',
        'admin1CodesASCII.txt' => 'https://download.geonames.org/export/dump/admin1CodesASCII.txt',
        'cities.zip'           => 'https://download.geonames.org/export/dump/cities{min}.zip',
        'airports.csv'         => 'https://davidmegginson.github.io/ourairports-data/airports.csv',
    ];
    public const SIZES  = [15000, 5000, 1000, 500];
    public const CREDIT = 'Data negara dan kota: GeoNames (geonames.org, CC BY 4.0). Kode bandara: OurAirports (ourairports.com, domain publik).';

    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    // ---------- parsing the downloaded files (pure functions, tested in tests/unit/GeoTest.php) ----------

    /** countryInfo.txt: tab separated, comment lines start with #. */
    public static function parseCountries(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) as $line) {
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $c = explode("\t", $line);
            if (count($c) < 17 || ! preg_match('/^[A-Z]{2}$/', $c[0])) {
                continue;
            }
            $out[$c[0]] = ['iso2' => $c[0], 'iso3' => substr($c[1], 0, 3), 'name' => self::cut($c[4], 120), 'name_id' => self::nameId($c[0], $c[4]),
                'capital' => self::cut($c[5], 120), 'continent' => substr($c[8], 0, 2), 'population' => max(0, (int) $c[7]),
                'geonameid' => ctype_digit($c[16]) ? (int) $c[16] : null];
        }

        return $out;
    }

    /** admin1CodesASCII.txt: "CN.22<TAB>Beijing<TAB>Beijing<TAB>2038349". */
    public static function parseRegions(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $c = explode("\t", $line);
            if (count($c) < 2 || ! preg_match('/^([A-Z]{2})\.[\w-]{1,20}$/', $c[0], $m)) {
                continue;
            }
            $out[$c[0]] = ['code' => $c[0], 'country' => $m[1], 'name' => self::cut($c[1], 160)];
        }

        return $out;
    }

    /**
     * One line of citiesNNN.txt (19 tab separated columns: id, name, asciiname, alternatenames, lat, lon, feature class,
     * feature code, country, cc2, admin1, admin2, admin3, admin4, population, elevation, dem, timezone, modified).
     */
    public static function parseCity(string $line): ?array
    {
        $c = explode("\t", rtrim($line, "\r\n"));
        if (count($c) < 18 || ! ctype_digit($c[0]) || ! preg_match('/^[A-Z]{2}$/', $c[8]) || ! is_numeric($c[4]) || ! is_numeric($c[5])) {
            return null;
        }

        return ['id' => (int) $c[0], 'country' => $c[8], 'region' => $c[10] !== '' ? $c[8] . '.' . $c[10] : '', 'name' => self::cut($c[1], 200),
            'ascii' => self::cut($c[2] !== '' ? $c[2] : $c[1], 200), 'lat' => round((float) $c[4], 5), 'lon' => round((float) $c[5], 5),
            'population' => max(0, min(4294967295, (int) $c[14])), 'timezone' => self::cut($c[17], 40), 'airport' => '', 'airport_big' => 0];
    }

    /**
     * airports.csv (OurAirports): keeps airports with an IATA code and scheduled flights, keyed by country and lower-case
     * town name. Per town the biggest airport wins (large before medium before small).
     */
    public static function parseAirports($fh): array
    {
        $head = fgetcsv($fh, 0, ',', '"', '\\');
        if (! $head) {
            return [];
        }
        $i    = array_flip($head);
        $rank = ['large_airport' => 3, 'medium_airport' => 2, 'small_airport' => 1];
        $out  = [];
        while (($r = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            $type = $r[$i['type']] ?? '';
            $iata = strtoupper(trim($r[$i['iata_code']] ?? ''));
            $town = self::key($r[$i['municipality']] ?? '');
            $cc   = $r[$i['iso_country']] ?? '';
            if (! isset($rank[$type]) || ! preg_match('/^[A-Z]{3}$/', $iata) || $town === '' || ($r[$i['scheduled_service']] ?? '') !== 'yes') {
                continue;
            }
            $k = $cc . '|' . $town;
            if (! isset($out[$k]) || $rank[$type] > $out[$k]['rank']) {
                $out[$k] = ['iata' => $iata, 'big' => $type === 'large_airport', 'rank' => $rank[$type]];
            }
        }

        return $out;
    }

    // ---------- import ----------

    /**
     * Replaces the geo tables with the files in $dir (countryInfo.txt, admin1CodesASCII.txt, cities*.txt or cities*.zip,
     * optional airports.csv). Returns counts. The custom trip masters are not touched.
     */
    public function import(string $dir, ?callable $say = null): array
    {
        $say ??= static fn () => null;
        $read = static function (string $f) use ($dir): string {
            $p = rtrim($dir, '/') . '/' . $f;
            if (! is_file($p)) {
                throw new \RuntimeException("File {$f} tidak ada di {$dir}.");
            }

            return (string) file_get_contents($p);
        };
        $countries = self::parseCountries($read('countryInfo.txt'));
        $regions   = self::parseRegions($read('admin1CodesASCII.txt'));
        if (! $countries) {
            throw new \RuntimeException('countryInfo.txt tidak berisi daftar negara GeoNames.');
        }
        $airports = [];
        if (is_file($dir . '/airports.csv')) {
            $fh       = fopen($dir . '/airports.csv', 'rb');
            $airports = self::parseAirports($fh);
            fclose($fh);
            $say(count($airports) . ' kota punya bandara berjadwal.');
        }
        [$fh, $close] = $this->openCities($dir);

        $this->db->transException(true)->transStart();
        foreach (['geo_cities', 'geo_regions', 'geo_countries'] as $t) {
            $this->db->table($t)->emptyTable();
        }
        foreach (array_chunk(array_values($countries), 500) as $part) {
            $this->db->table('geo_countries')->insertBatch($part);
        }
        foreach (array_chunk(array_values($regions), 1000) as $part) {
            $this->db->table('geo_regions')->insertBatch($part);
        }
        $batch = [];
        $n     = 0;
        while (($line = fgets($fh)) !== false) {
            $c = self::parseCity($line);
            if (! $c || ! isset($countries[$c['country']])) {
                continue;
            }
            $ap = $airports[$c['country'] . '|' . self::key($c['ascii'])] ?? $airports[$c['country'] . '|' . self::key($c['name'])] ?? null;
            if ($ap) {
                $c['airport']     = $ap['iata'];
                $c['airport_big'] = $ap['big'] ? 1 : 0;
            }
            $batch[] = $c;
            if (count($batch) === 1000) {
                $this->db->table('geo_cities')->insertBatch($batch);
                $n += 1000;
                $batch = [];
                $say("{$n} kota...");
            }
        }
        if ($batch) {
            $this->db->table('geo_cities')->insertBatch($batch);
            $n += count($batch);
        }
        $close();
        $this->db->transComplete();

        return ['countries' => count($countries), 'regions' => count($regions), 'cities' => $n,
            'airports' => $this->db->table('geo_cities')->where('airport !=', '')->countAllResults()];
    }

    /** Opens cities*.txt, or the .txt inside cities*.zip, in $dir. */
    private function openCities(string $dir): array
    {
        $txt = glob(rtrim($dir, '/') . '/cities*.txt') ?: [];
        if ($txt) {
            $fh = fopen($txt[0], 'rb');

            return [$fh, static fn () => fclose($fh)];
        }
        $zip = glob(rtrim($dir, '/') . '/cities*.zip') ?: [];
        if (! $zip) {
            throw new \RuntimeException("File kota GeoNames (cities15000.zip) tidak ada di {$dir}.");
        }
        // cities15000.zip holds one file, cities15000.txt; read it straight from the zip
        $z = new \ZipArchive();
        if ($z->open($zip[0]) !== true) {
            throw new \RuntimeException('File zip kota tidak bisa dibuka.');
        }
        $name = null;
        for ($i = 0; $i < $z->numFiles; $i++) {
            if (str_ends_with((string) $z->getNameIndex($i), '.txt')) {
                $name = $z->getNameIndex($i);
                break;
            }
        }
        $z->close();
        $fh = $name !== null ? fopen('zip://' . $zip[0] . '#' . $name, 'rb') : false;
        if (! $fh) {
            throw new \RuntimeException('File zip kota tidak berisi daftar kota GeoNames.');
        }

        return [$fh, static fn () => fclose($fh)];
    }

    // ---------- reading (owner API) ----------

    public function ready(): bool
    {
        return $this->db->tableExists('geo_countries') && $this->db->table('geo_countries')->countAllResults() > 0;
    }

    /** All countries, or those whose English/Indonesian name or code starts or contains $q. */
    public function countries(string $q = ''): array
    {
        $b = $this->db->table('geo_countries c')
            ->select('c.iso2, c.iso3, c.name, c.name_id, c.capital, c.continent, c.population, (SELECT COUNT(*) FROM geo_cities g WHERE g.country = c.iso2) AS cities', false)
            ->orderBy('c.name');
        $q = trim($q);
        if ($q !== '') {
            $b->groupStart()->like('c.name', $q)->orLike('c.name_id', $q)->orWhere('c.iso2', strtoupper($q))->orWhere('c.iso3', strtoupper($q))->groupEnd();
        }

        return array_map(static fn ($r) => ['iso2' => $r['iso2'], 'iso3' => $r['iso3'], 'name' => $r['name'], 'nameId' => $r['name_id'] !== '' ? $r['name_id'] : $r['name'],
            'capital' => $r['capital'], 'continent' => $r['continent'], 'population' => (int) $r['population'], 'cities' => (int) $r['cities']], $b->get()->getResultArray());
    }

    public function country(string $iso): ?array
    {
        foreach ($this->countries() as $c) {
            if ($c['iso2'] === strtoupper($iso)) {
                return $c;
            }
        }

        return null;
    }

    /** Provinces/states of one country, with how many listed cities each has. */
    public function regions(string $iso): array
    {
        $iso = strtoupper($iso);

        return array_map(static fn ($r) => ['code' => $r['code'], 'name' => $r['name'], 'cities' => (int) $r['cities']], $this->db->table('geo_regions r')
            ->select('r.code, r.name, (SELECT COUNT(*) FROM geo_cities g WHERE g.region = r.code) AS cities', false)
            ->where('r.country', $iso)->orderBy('r.name')->get()->getResultArray());
    }

    /** Cities of one country, biggest first; $q matches the name, $region a province code. */
    public function cities(string $iso, string $q = '', string $region = '', int $limit = 50, int $offset = 0): array
    {
        $iso = strtoupper($iso);
        $b   = $this->db->table('geo_cities g')->select('g.*, r.name AS region_name')->join('geo_regions r', 'r.code = g.region', 'left')
            ->where('g.country', $iso);
        if (trim($q) !== '') {
            $b->groupStart()->like('g.name', trim($q))->orLike('g.ascii', trim($q))->groupEnd();
        }
        if ($region !== '') {
            $b->where('g.region', $region);
        }
        $total = (clone $b)->countAllResults();
        $rows  = $b->orderBy('g.population', 'DESC')->orderBy('g.name')->limit(max(1, min(500, $limit)), max(0, $offset))->get()->getResultArray();

        return ['total' => $total, 'cities' => array_map(static fn ($r) => ['geoId' => (int) $r['id'], 'name' => $r['name'], 'ascii' => $r['ascii'],
            'region' => $r['region'], 'regionName' => (string) ($r['region_name'] ?? ''), 'lat' => (float) $r['lat'], 'lon' => (float) $r['lon'],
            'population' => (int) $r['population'], 'airport' => $r['airport'], 'airportBig' => (bool) $r['airport_big']], $rows)];
    }

    // ---------- helpers ----------

    /** Straight-line distance in km between two points (haversine), for the travel time hint in the owner panel. */
    public static function km(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $r = M_PI / 180;
        $a = sin(($lat2 - $lat1) * $r / 2) ** 2 + cos($lat1 * $r) * cos($lat2 * $r) * sin(($lon2 - $lon1) * $r / 2) ** 2;

        return (int) round(6371 * 2 * asin(min(1, sqrt($a))));
    }

    private static function nameId(string $iso, string $fallback): string
    {
        if (class_exists(\Locale::class)) {
            $n = \Locale::getDisplayRegion('-' . $iso, 'id');
            if ($n !== '' && $n !== $iso) {
                return self::cut($n, 120);
            }
        }

        return self::cut($fallback, 120);
    }

    private static function key(string $s): string
    {
        $s = strtolower(trim($s));
        if (function_exists('iconv')) {
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $s);
            $s = $t !== false ? $t : $s;
        }

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    private static function cut(string $s, int $n): string
    {
        return mb_substr(trim($s), 0, $n);
    }
}
