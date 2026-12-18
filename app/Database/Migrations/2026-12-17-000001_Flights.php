<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Group flights per departure (outbound + return) with schedule and live status from AirLabs, and a daily API call counter. */
class Flights extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'departure_id' => ['type' => 'VARCHAR', 'constraint' => 40],
            'leg'          => ['type' => 'ENUM', 'constraint' => ['go', 'back']],
            'flight_no'    => ['type' => 'VARCHAR', 'constraint' => 8, 'comment' => 'IATA, mis. GA874'],
            'date'         => ['type' => 'DATE', 'comment' => 'Tanggal berangkat, waktu setempat bandara'],
            'dep_iata'     => ['type' => 'VARCHAR', 'constraint' => 4, 'default' => ''],
            'arr_iata'     => ['type' => 'VARCHAR', 'constraint' => 4, 'default' => ''],
            'dep_time'     => ['type' => 'DATETIME', 'null' => true, 'comment' => 'Jadwal, waktu setempat'],
            'arr_time'     => ['type' => 'DATETIME', 'null' => true, 'comment' => 'Jadwal, waktu setempat'],
            'dep_utc'      => ['type' => 'DATETIME', 'null' => true],
            'utc_guessed'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'comment' => '1 = zona waktu bandara belum diketahui, dianggap WIB'],
            'est_dep'      => ['type' => 'DATETIME', 'null' => true, 'comment' => 'Perkiraan berangkat, waktu setempat'],
            'delay_min'    => ['type' => 'INT', 'null' => true],
            'status'       => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => '', 'comment' => 'scheduled, active, landed, cancelled'],
            'terminal'     => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => ''],
            'gate'         => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => ''],
            'looked_up_at' => ['type' => 'DATETIME', 'null' => true, 'comment' => 'Jadwal berhasil diambil'],
            'checked_at'   => ['type' => 'DATETIME', 'null' => true, 'comment' => 'Cek status terakhir'],
            'note'         => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => ''],
        ]);
        $this->forge->addPrimaryKey(['departure_id', 'leg']);
        $this->forge->addKey('dep_utc');
        $this->forge->addForeignKey('departure_id', 'departures', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('flights');

        $this->forge->addField([
            'day' => ['type' => 'DATE'],
            'n'   => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addPrimaryKey('day');
        $this->forge->createTable('api_calls');
    }

    public function down()
    {
        $this->forge->dropTable('api_calls', true);
        $this->forge->dropTable('flights', true);
    }
}
