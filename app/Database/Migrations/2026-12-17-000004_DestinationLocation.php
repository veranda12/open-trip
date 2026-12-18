<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Map position of a destination for the route map on the home page (empty = not drawn on the map). */
class DestinationLocation extends Migration
{
    public function up()
    {
        $this->forge->addColumn('destinations', [
            'lat'     => ['type' => 'DECIMAL', 'constraint' => '7,4', 'null' => true, 'after' => 'country_en'],
            'lon'     => ['type' => 'DECIMAL', 'constraint' => '7,4', 'null' => true, 'after' => 'lat'],
            'airport' => ['type' => 'CHAR', 'constraint' => 3, 'null' => true, 'after' => 'lon', 'comment' => 'Kode IATA bandara terdekat'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('destinations', ['lat', 'lon', 'airport']);
    }
}
