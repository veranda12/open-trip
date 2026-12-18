<?php

namespace App\Database\Seeds;

use App\Libraries\Trips;
use CodeIgniter\Database\Seeder;

/** Sample destinations, packages and settings from demo-data.json. Run: php spark db:seed DemoSeeder */
class DemoSeeder extends Seeder
{
    public function run()
    {
        (new Trips($this->db))->resetDemo();
    }
}
