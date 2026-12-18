<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Struck-through ("coret") price shown above the private-trip price of a destination; NULL = none. Display only. */
class PrivateStrikePrice extends Migration
{
    public function up()
    {
        $this->forge->addColumn('destinations', [
            'private_price_strike' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'private_price', 'comment' => 'Harga coret per orang, hanya tampilan'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('destinations', 'private_price_strike');
    }
}
