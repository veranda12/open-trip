<?php

namespace App\Database\Seeds;

use App\Libraries\PrivateTrip;
use CodeIgniter\Database\Seeder;

/**
 * Sample private trip settings for five of the demo packages, so /private-trip has something to show.
 * Only touches packages with these ids that have no private settings yet; packages the owner already set are left alone.
 * Every number can be changed afterwards in the owner panel (Katalog > Private trip).
 * Run: php spark db:seed PrivateTripSeeder
 */
class PrivateTripSeeder extends Seeder
{
    private const SAMPLES = [
        'jepang-musim-semi' => ['minPax' => 2, 'maxPax' => 12, 'price' => 16500000, 'strike' => 18000000, 'surcharge' => 3000000, 'leadDays' => 30, 'groups' => 2],
        'seoul-musim-gugur' => ['minPax' => 2, 'maxPax' => 10, 'price' => 11000000, 'strike' => 0, 'surcharge' => 2500000, 'leadDays' => 21, 'groups' => 1],
        'bali-komodo'       => ['minPax' => 2, 'maxPax' => 15, 'price' => 9900000, 'strike' => 11000000, 'surcharge' => 1500000, 'leadDays' => 14, 'groups' => 2],
        'raja-ampat'        => ['minPax' => 4, 'maxPax' => 12, 'price' => 13500000, 'strike' => 0, 'surcharge' => 4000000, 'leadDays' => 30, 'groups' => 1],
        'jogja-heritage'    => ['minPax' => 2, 'maxPax' => 20, 'price' => 0, 'strike' => 0, 'surcharge' => 1000000, 'leadDays' => 7, 'groups' => 0],
    ];

    public function run()
    {
        foreach (self::SAMPLES as $id => $cfg) {
            $row = $this->db->table('packages')->select('private_cfg')->where('id', $id)->get()->getRowArray();
            if (! $row || ($row['private_cfg'] ?? null) !== null) {
                continue;
            }
            $this->db->table('packages')->where('id', $id)->update([
                'private_cfg' => json_encode(PrivateTrip::cfg(['enabled' => true] + $cfg + ['blackout' => []])),
            ]);
        }
    }
}
