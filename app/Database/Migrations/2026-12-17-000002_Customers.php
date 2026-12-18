<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Customer accounts (separate from owner users), password reset tokens, and the account that made a booking. */
class Customers extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'name'          => ['type' => 'VARCHAR', 'constraint' => 120],
            'email'         => ['type' => 'VARCHAR', 'constraint' => 160],
            'wa'            => ['type' => 'VARCHAR', 'constraint' => 30],
            'password_hash' => ['type' => 'VARCHAR', 'constraint' => 255],
            'session_ver'   => ['type' => 'INT', 'unsigned' => true, 'default' => 1, 'comment' => 'Naik saat password diganti; sesi lama jadi tidak berlaku'],
            'lang'          => ['type' => 'VARCHAR', 'constraint' => 2, 'default' => 'id'],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('email');
        $this->forge->createTable('customers');

        $this->forge->addField([
            'token_hash'  => ['type' => 'CHAR', 'constraint' => 64, 'comment' => 'sha256 dari token di link; token asli tidak disimpan'],
            'customer_id' => ['type' => 'INT', 'unsigned' => true],
            'expires_at'  => ['type' => 'DATETIME'],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('token_hash');
        $this->forge->addKey('customer_id');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('password_resets');

        $this->forge->addColumn('bookings', [
            'customer_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'id'],
        ]);
        $this->forge->addKey('customer_id', false, false, 'bookings_customer');
        $this->forge->processIndexes('bookings');
        $this->db->query('ALTER TABLE bookings ADD CONSTRAINT bookings_customer_fk FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL ON UPDATE CASCADE');
    }

    public function down()
    {
        $this->db->query('ALTER TABLE bookings DROP FOREIGN KEY bookings_customer_fk');
        $this->forge->dropKey('bookings', 'bookings_customer');
        $this->forge->dropColumn('bookings', 'customer_id');
        $this->forge->dropTable('password_resets', true);
        $this->forge->dropTable('customers', true);
    }
}
