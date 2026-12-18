<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTripTables extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'k' => ['type' => 'VARCHAR', 'constraint' => 40],
            'v' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('k');
        $this->forge->createTable('settings');

        $this->forge->addField([
            'id'             => ['type' => 'VARCHAR', 'constraint' => 40],
            'position'       => ['type' => 'INT', 'default' => 0],
            'name'           => ['type' => 'VARCHAR', 'constraint' => 120],
            'country'        => ['type' => 'VARCHAR', 'constraint' => 80],
            'direction'      => ['type' => 'ENUM', 'constraint' => ['out', 'in']],
            'days'           => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 1],
            'private_price'  => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'private_ticket' => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'art'            => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => ''],
            'image'          => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => ''],
            'description'    => ['type' => 'TEXT', 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('destinations');

        $this->forge->addField([
            'id'                => ['type' => 'VARCHAR', 'constraint' => 40],
            'position'          => ['type' => 'INT', 'default' => 0],
            'title'             => ['type' => 'VARCHAR', 'constraint' => 160],
            'direction'         => ['type' => 'ENUM', 'constraint' => ['out', 'in']],
            'origin'            => ['type' => 'VARCHAR', 'constraint' => 120],
            'days'              => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 1],
            'land_price'        => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'ticket_price'      => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'lodging'           => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => ''],
            'meals_per_day'     => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 0],
            'art'               => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => ''],
            'image'             => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => ''],
            'allow_self_ticket' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'published'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'includes'          => ['type' => 'TEXT', 'null' => true, 'comment' => 'JSON array of strings'],
            'excludes'          => ['type' => 'TEXT', 'null' => true, 'comment' => 'JSON array of strings'],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('packages');

        $this->forge->addField([
            'package_id'     => ['type' => 'VARCHAR', 'constraint' => 40],
            'destination_id' => ['type' => 'VARCHAR', 'constraint' => 40],
            'position'       => ['type' => 'SMALLINT', 'default' => 0],
        ]);
        $this->forge->addPrimaryKey(['package_id', 'destination_id']);
        $this->forge->addKey('destination_id');
        $this->forge->addForeignKey('package_id', 'packages', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('destination_id', 'destinations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('package_destinations');

        $this->forge->addField([
            'id'           => ['type' => 'VARCHAR', 'constraint' => 40],
            'package_id'   => ['type' => 'VARCHAR', 'constraint' => 40],
            'date'         => ['type' => 'DATE'],
            'seats'        => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'booked'       => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'ticket_price' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true, 'comment' => 'NULL = pakai harga tiket paket'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['package_id', 'date']);
        $this->forge->addForeignKey('package_id', 'packages', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('departures');

        // Bookings keep a snapshot (title, date, quote) so they survive package/departure edits and deletes.
        $this->forge->addField([
            'id'           => ['type' => 'VARCHAR', 'constraint' => 16],
            'kind'         => ['type' => 'ENUM', 'constraint' => ['open', 'private']],
            'status'       => ['type' => 'VARCHAR', 'constraint' => 30],
            'package_id'   => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'departure_id' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'title'        => ['type' => 'VARCHAR', 'constraint' => 160, 'default' => ''],
            'date'         => ['type' => 'DATE', 'null' => true],
            'qty'          => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'pax'          => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'direction'    => ['type' => 'VARCHAR', 'constraint' => 3, 'null' => true],
            'dest_ids'     => ['type' => 'TEXT', 'null' => true, 'comment' => 'JSON array'],
            'ticket_mode'  => ['type' => 'ENUM', 'constraint' => ['owner', 'self']],
            'quote'        => ['type' => 'TEXT', 'null' => true, 'comment' => 'JSON'],
            'total'        => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 120],
            'wa'           => ['type' => 'VARCHAR', 'constraint' => 30],
            'email'        => ['type' => 'VARCHAR', 'constraint' => 160, 'default' => ''],
            'note'         => ['type' => 'TEXT', 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('created_at');
        $this->forge->createTable('bookings');

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'email'         => ['type' => 'VARCHAR', 'constraint' => 160],
            'password_hash' => ['type' => 'VARCHAR', 'constraint' => 255],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('email');
        $this->forge->createTable('users');
    }

    public function down()
    {
        foreach (['users', 'bookings', 'departures', 'package_destinations', 'packages', 'destinations', 'settings'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
