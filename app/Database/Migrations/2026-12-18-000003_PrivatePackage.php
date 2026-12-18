<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Private trip from an existing package: the owner's settings per package as JSON (see App\Libraries\PrivateTrip::cfg()).
 * NULL = private not offered for that package. Requests are bookings of kind 'private' with this package_id.
 */
class PrivatePackage extends Migration
{
    public function up()
    {
        $this->forge->addColumn('packages', [
            'private_cfg' => ['type' => 'TEXT', 'null' => true, 'after' => 'allow_self_ticket'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('packages', 'private_cfg');
    }
}
