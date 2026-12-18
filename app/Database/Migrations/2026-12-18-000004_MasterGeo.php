<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Master data for custom trip.
 * 1. A free world list of countries, provinces/states and cities (GeoNames, CC BY 4.0) with airport codes (OurAirports,
 *    public domain), filled by `php spark geo:import`. The owner panel searches it to fill the custom trip masters, so the
 *    site never calls a third party while a customer is on it. These tables can be emptied and imported again at any time.
 * 2. Links from the custom trip masters to that list: a country's ISO code, a region's GeoNames province code, and a city's
 *    GeoNames id with its coordinates (used to show the straight-line distance when the owner sets a travel time).
 */
class MasterGeo extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'iso2'       => ['type' => 'CHAR', 'constraint' => 2],
            'iso3'       => ['type' => 'CHAR', 'constraint' => 3, 'default' => ''],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 120, 'comment' => 'English name (GeoNames)'],
            'name_id'    => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => '', 'comment' => 'Indonesian name'],
            'capital'    => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => ''],
            'continent'  => ['type' => 'CHAR', 'constraint' => 2, 'default' => ''],
            'population' => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'geonameid'  => ['type' => 'INT', 'unsigned' => true, 'null' => true],
        ]);
        $this->forge->addPrimaryKey('iso2');
        $this->forge->createTable('geo_countries');

        $this->forge->addField([
            'code'    => ['type' => 'VARCHAR', 'constraint' => 24, 'comment' => 'Country code and province code, for example CN.22'],
            'country' => ['type' => 'CHAR', 'constraint' => 2],
            'name'    => ['type' => 'VARCHAR', 'constraint' => 160],
        ]);
        $this->forge->addPrimaryKey('code');
        $this->forge->addKey('country');
        $this->forge->createTable('geo_regions');

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'comment' => 'GeoNames id'],
            'country'     => ['type' => 'CHAR', 'constraint' => 2],
            'region'      => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => '', 'comment' => 'geo_regions.code'],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 200],
            'ascii'       => ['type' => 'VARCHAR', 'constraint' => 200],
            'lat'         => ['type' => 'DECIMAL', 'constraint' => '8,5'],
            'lon'         => ['type' => 'DECIMAL', 'constraint' => '8,5'],
            'population'  => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'timezone'    => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => ''],
            'airport'     => ['type' => 'VARCHAR', 'constraint' => 3, 'default' => '', 'comment' => 'IATA code of the biggest airport serving the city'],
            'airport_big' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'comment' => 'Large airport with scheduled flights (likely international)'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['country', 'population']);
        $this->forge->addKey(['country', 'ascii']);
        $this->forge->createTable('geo_cities');

        $this->forge->addColumn('ct_countries', [
            'iso2' => ['type' => 'CHAR', 'constraint' => 2, 'default' => '', 'after' => 'name_en'],
        ]);
        $this->forge->addColumn('ct_regions', [
            'geo_code' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => '', 'after' => 'name_en'],
        ]);
        $this->forge->addColumn('ct_cities', [
            'geo_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'day_price'],
            'lat'    => ['type' => 'DECIMAL', 'constraint' => '8,5', 'null' => true, 'after' => 'geo_id'],
            'lon'    => ['type' => 'DECIMAL', 'constraint' => '8,5', 'null' => true, 'after' => 'lat'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('ct_cities', ['geo_id', 'lat', 'lon']);
        $this->forge->dropColumn('ct_regions', 'geo_code');
        $this->forge->dropColumn('ct_countries', 'iso2');
        foreach (['geo_cities', 'geo_regions', 'geo_countries'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
