<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Custom trip (replaces the private trip builder). The owner sets, per country: regions, the cities of each region (with an
 * international airport flag and a daily price), the attractions of each city (visit length and price), the travel time between
 * cities that may follow each other, and the limits of a trip. The customer builds one day per city inside one country.
 * Checked by app/Libraries/CustomTrip.php. Bookings keep kind = 'private' (so payments and old requests keep working) with the
 * itinerary in their quote JSON; owner_note holds the reason when the owner turns a request down.
 */
class CustomTrip extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'               => ['type' => 'VARCHAR', 'constraint' => 40],
            'position'         => ['type' => 'INT', 'default' => 0],
            'name'             => ['type' => 'VARCHAR', 'constraint' => 80],
            'name_en'          => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => ''],
            'direction'        => ['type' => 'ENUM', 'constraint' => ['out', 'in'], 'default' => 'out'],
            'active'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'image'            => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => ''],
            'description'      => ['type' => 'TEXT', 'null' => true],
            'description_en'   => ['type' => 'TEXT', 'null' => true],
            'ticket_price'     => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'comment' => 'Perkiraan tiket pesawat pulang pergi per orang'],
            'min_days'         => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 4],
            'max_days'         => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 10],
            'min_pax'          => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 2],
            'lead_days'        => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 30, 'comment' => 'Pesan paling lambat sekian hari sebelum berangkat'],
            'max_hours_day'    => ['type' => 'DECIMAL', 'constraint' => '4,1', 'default' => 8, 'comment' => 'Jam kunjungan + perjalanan per hari'],
            'max_spots_day'    => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 4],
            'long_leg_hours'   => ['type' => 'DECIMAL', 'constraint' => '4,1', 'default' => 4, 'comment' => 'Perjalanan antar kota di atas ini = perjalanan jauh'],
            'long_leg_mode'    => ['type' => 'ENUM', 'constraint' => ['travel', 'block'], 'default' => 'travel', 'comment' => 'travel = jadi hari perjalanan, block = tidak boleh'],
            'travel_day_spots' => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 1],
            'two_region_days'  => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 7, 'comment' => '0 = selalu satu wilayah'],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('ct_countries');

        $this->forge->addField([
            'id'         => ['type' => 'VARCHAR', 'constraint' => 40],
            'country_id' => ['type' => 'VARCHAR', 'constraint' => 40],
            'position'   => ['type' => 'INT', 'default' => 0],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 120],
            'name_en'    => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => ''],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('country_id');
        $this->forge->addForeignKey('country_id', 'ct_countries', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('ct_regions');

        $this->forge->addField([
            'id'           => ['type' => 'VARCHAR', 'constraint' => 40],
            'country_id'   => ['type' => 'VARCHAR', 'constraint' => 40],
            'region_id'    => ['type' => 'VARCHAR', 'constraint' => 40],
            'position'     => ['type' => 'INT', 'default' => 0],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 120],
            'name_en'      => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => ''],
            'intl_airport' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'airport'      => ['type' => 'VARCHAR', 'constraint' => 3, 'default' => ''],
            'day_price'    => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'comment' => 'Hotel, pemandu, kendaraan per orang per hari'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('country_id');
        $this->forge->addKey('region_id');
        $this->forge->addForeignKey('country_id', 'ct_countries', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('region_id', 'ct_regions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('ct_cities');

        $this->forge->addField([
            'id'       => ['type' => 'VARCHAR', 'constraint' => 40],
            'city_id'  => ['type' => 'VARCHAR', 'constraint' => 40],
            'position' => ['type' => 'INT', 'default' => 0],
            'name'     => ['type' => 'VARCHAR', 'constraint' => 120],
            'name_en'  => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => ''],
            'hours'    => ['type' => 'DECIMAL', 'constraint' => '3,1', 'default' => 2, 'comment' => 'Perkiraan lama kunjungan'],
            'price'    => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'comment' => 'Tiket masuk/aktivitas per orang'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('city_id');
        $this->forge->addForeignKey('city_id', 'ct_cities', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('ct_spots');

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'country_id' => ['type' => 'VARCHAR', 'constraint' => 40],
            'city_a'     => ['type' => 'VARCHAR', 'constraint' => 40],
            'city_b'     => ['type' => 'VARCHAR', 'constraint' => 40],
            'hours'      => ['type' => 'DECIMAL', 'constraint' => '4,1', 'default' => 1],
            'price'      => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'comment' => 'Transport antar kota per orang'],
            'mode'       => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => ''],
            'mode_en'    => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => ''],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['city_a', 'city_b']);
        $this->forge->addKey('country_id');
        $this->forge->addForeignKey('country_id', 'ct_countries', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('city_a', 'ct_cities', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('city_b', 'ct_cities', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('ct_legs');

        $this->forge->addColumn('bookings', [
            'owner_note' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Alasan owner menolak permintaan custom trip, tampil ke customer'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('bookings', 'owner_note');
        foreach (['ct_legs', 'ct_spots', 'ct_cities', 'ct_regions', 'ct_countries'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
