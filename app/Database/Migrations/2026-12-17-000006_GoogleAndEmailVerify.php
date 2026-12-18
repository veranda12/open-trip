<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Login with Google (google_id; such accounts have no password) and email verification for sign-ups by form.
 * Accounts that exist when this runs count as verified, so nobody is locked out.
 */
class GoogleAndEmailVerify extends Migration
{
    public function up()
    {
        $this->forge->addColumn('customers', [
            'google_id'         => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true, 'after' => 'wa', 'comment' => 'Google "sub"; akun Google tanpa password'],
            'email_verified_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'password_hash'],
        ]);
        $this->forge->modifyColumn('customers', ['password_hash' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true]]);
        $this->db->query('ALTER TABLE customers ADD UNIQUE KEY customers_google (google_id)');
        $this->db->query('UPDATE customers SET email_verified_at = COALESCE(created_at, NOW())');

        $this->forge->addField([
            'token_hash'  => ['type' => 'CHAR', 'constraint' => 64, 'comment' => 'sha256 dari token di link verifikasi'],
            'customer_id' => ['type' => 'INT', 'unsigned' => true],
            'expires_at'  => ['type' => 'DATETIME'],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('token_hash');
        $this->forge->addKey('customer_id');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('email_verifications');
    }

    public function down()
    {
        $this->forge->dropTable('email_verifications', true);
        $this->db->query('ALTER TABLE customers DROP INDEX customers_google');
        $this->db->query("UPDATE customers SET password_hash = '' WHERE password_hash IS NULL");
        $this->forge->modifyColumn('customers', ['password_hash' => ['type' => 'VARCHAR', 'constraint' => 255]]);
        $this->forge->dropColumn('customers', ['google_id', 'email_verified_at']);
    }
}
