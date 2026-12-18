<?php

namespace App\Database\Seeds;

use App\Libraries\Trips;
use CodeIgniter\Database\Seeder;

/**
 * Sample custom trip countries (China with four regions, South Korea with three) from custom-trip-data.json.
 * Leaves bookings, packages and other countries alone; a sample country with the same id is replaced.
 * Run: php spark db:seed CustomTripSeeder
 */
class CustomTripSeeder extends Seeder
{
    public function run()
    {
        (new Trips($this->db))->loadCustomDemo();
    }
}
