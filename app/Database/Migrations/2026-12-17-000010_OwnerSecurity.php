<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Owner two-step login (TOTP secret and the last code step used) and a log of what the owner does. */
class OwnerSecurity extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'totp_secret' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true, 'comment' => 'Base32; NULL = kode autentikator belum dipasang'],
            'totp_last'   => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'comment' => 'Langkah 30 detik terakhir yang dipakai; satu kode hanya berlaku sekali'],
        ]);

        $this->forge->addField([
            'id'      => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'at'      => ['type' => 'DATETIME'],
            'actor'   => ['type' => 'VARCHAR', 'constraint' => 160, 'default' => ''],
            'ip'      => ['type' => 'VARCHAR', 'constraint' => 45, 'default' => ''],
            'action'  => ['type' => 'VARCHAR', 'constraint' => 40],
            'target'  => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => ''],
            'detail'  => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('at');
        $this->forge->createTable('audit_log');
    }

    public function down()
    {
        $this->forge->dropTable('audit_log', true);
        $this->forge->dropColumn('users', ['totp_secret', 'totp_last']);
    }
}
