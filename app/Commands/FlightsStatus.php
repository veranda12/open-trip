<?php

namespace App\Commands;

use App\Libraries\Flights;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** For cron every 15 minutes: live status (delay, departed, cancelled) of group flights departing within 9 hours. */
class FlightsStatus extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'flights:status';
    protected $description = 'Perbarui status penerbangan grup (delay, berangkat, batal) dari AirLabs menjelang keberangkatan.';

    public function run(array $params)
    {
        $s = (new Flights())->updateStatuses();
        CLI::write("{$s['checked']} penerbangan dicek, {$s['delayed']} delay baru" . ($s['skipped'] ? ", {$s['skipped']} dilewati karena kuota harian habis" : '') . '.', 'green');

        return EXIT_SUCCESS;
    }
}
