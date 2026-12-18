<?php

namespace App\Commands;

use App\Libraries\Trips;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** For cron (e.g. every 15 minutes): unpaid bookings past their payment deadline become expired and free their seats. */
class BookingsExpire extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'bookings:expire';
    protected $description = 'Tandai pesanan yang lewat batas bayar sebagai kedaluwarsa dan lepas kursinya.';

    public function run(array $params)
    {
        $n = (new Trips())->expireStale();
        CLI::write("{$n} pesanan kedaluwarsa.", 'green');

        return EXIT_SUCCESS;
    }
}
