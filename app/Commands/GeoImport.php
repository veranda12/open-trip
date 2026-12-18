<?php

namespace App\Commands;

use App\Libraries\Geo;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Downloads the free world list of countries, provinces and cities (GeoNames, CC BY 4.0) and airport codes
 * (OurAirports, public domain) and loads them into the geo_* tables, for the owner panel's custom trip master data.
 * Only the geo_* tables are replaced; custom trip countries, cities and bookings stay as they are.
 */
class GeoImport extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'geo:import';
    protected $description = 'Impor daftar negara, provinsi, dan kota gratis (GeoNames + OurAirports) untuk master data custom trip.';
    protected $usage       = 'geo:import [--min 15000|5000|1000|500] [--dir folder] [--no-airports]';
    protected $options     = [
        '--min'         => 'Kota dengan penduduk minimal sekian (15000 bawaan, sekitar 33 ribu kota; 5000 sekitar 68 ribu; 1000 sekitar 160 ribu).',
        '--dir'         => 'Pakai file yang sudah diunduh di folder ini (countryInfo.txt, admin1CodesASCII.txt, cities15000.zip, airports.csv), tanpa unduh.',
        '--no-airports' => 'Lewati kode bandara OurAirports.',
    ];

    public function run(array $params)
    {
        $min = (int) (CLI::getOption('min') ?: 15000);
        if (! in_array($min, Geo::SIZES, true)) {
            CLI::error('--min harus salah satu dari: ' . implode(', ', Geo::SIZES));

            return EXIT_USER_INPUT;
        }
        $dir = (string) (CLI::getOption('dir') ?: '');
        if ($dir === '') {
            $dir = WRITEPATH . 'geo';
            if (! is_dir($dir) && ! mkdir($dir, 0775, true)) {
                CLI::error("Folder {$dir} tidak bisa dibuat.");

                return EXIT_ERROR;
            }
            foreach (Geo::SOURCES as $file => $url) {
                if ($file === 'airports.csv' && CLI::getOption('no-airports')) {
                    continue;
                }
                $url  = str_replace('{min}', (string) $min, $url);
                $save = $file === 'cities.zip' ? "cities{$min}.zip" : $file;
                CLI::write("Mengunduh {$url}");
                if (! $this->download($url, $dir . '/' . $save)) {
                    if ($file === 'airports.csv') {
                        CLI::write('Kode bandara dilewati (unduhan gagal). Kode bisa diisi manual di panel.', 'yellow');
                        continue;
                    }
                    CLI::error("Gagal mengunduh {$url}. Unduh manual lalu jalankan: php spark geo:import --dir folder-file");

                    return EXIT_ERROR;
                }
            }
            // only the zip of the chosen size may be read
            foreach (glob($dir . '/cities*.zip') ?: [] as $z) {
                if (basename($z) !== "cities{$min}.zip") {
                    @unlink($z);
                }
            }
        } elseif (! is_dir($dir) && is_dir(ROOTPATH . $dir)) {
            $dir = ROOTPATH . $dir; // spark runs from public/, so a relative folder is read from the project folder
        } elseif (! is_dir($dir)) {
            CLI::error("Folder {$dir} tidak ada.");

            return EXIT_USER_INPUT;
        }

        try {
            $n = (new Geo())->import($dir, static fn ($m) => CLI::print("\r{$m}   "));
        } catch (\Throwable $e) {
            CLI::newLine();
            CLI::error('Impor gagal: ' . $e->getMessage());

            return EXIT_ERROR;
        }
        CLI::newLine();
        CLI::write("Selesai: {$n['countries']} negara, {$n['regions']} provinsi/negara bagian, {$n['cities']} kota ({$n['airports']} dengan kode bandara).", 'green');
        CLI::write(Geo::CREDIT);

        return EXIT_SUCCESS;
    }

    private function download(string $url, string $to): bool
    {
        $fh = fopen($to . '.part', 'wb');
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_FAILONERROR => true, CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 600, CURLOPT_USERAGENT => 'open-trip-geo-import']);
        $ok = curl_exec($ch) !== false;
        curl_close($ch);
        fclose($fh);
        if (! $ok || filesize($to . '.part') < 100) {
            @unlink($to . '.part');

            return false;
        }

        return rename($to . '.part', $to);
    }
}
