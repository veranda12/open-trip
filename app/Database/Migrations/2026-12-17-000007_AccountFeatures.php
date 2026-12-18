<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Account area: profile photo and address, favourite trips, saved travellers, and points redeemed on a booking. */
class AccountFeatures extends Migration
{
    public function up()
    {
        $this->forge->addColumn('customers', [
            'photo'   => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true, 'after' => 'wa', 'comment' => 'uploads/avatars/...'],
            'address' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'photo'],
        ]);
        $this->forge->addColumn('bookings', [
            'points_used' => ['type' => 'INT', 'unsigned' => true, 'default' => 0, 'comment' => 'Poin yang dipakai sebagai potongan (1 poin = Rp1); sudah termasuk dalam total'],
        ]);

        $this->forge->addField([
            'customer_id' => ['type' => 'INT', 'unsigned' => true],
            'package_id'  => ['type' => 'VARCHAR', 'constraint' => 40],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey(['customer_id', 'package_id']);
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('package_id', 'packages', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('favorites');

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'customer_id'     => ['type' => 'INT', 'unsigned' => true],
            'full_name'       => ['type' => 'VARCHAR', 'constraint' => 120],
            'passport_no'     => ['type' => 'VARCHAR', 'constraint' => 20],
            'passport_expiry' => ['type' => 'DATE'],
            'birth_date'      => ['type' => 'DATE'],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['customer_id', 'passport_no']);
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('saved_travelers');
    }

    public function down()
    {
        $this->forge->dropTable('saved_travelers', true);
        $this->forge->dropTable('favorites', true);
        $this->forge->dropColumn('bookings', 'points_used');
        $this->forge->dropColumn('customers', ['photo', 'address']);
    }
}
