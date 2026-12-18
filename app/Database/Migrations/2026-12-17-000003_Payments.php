<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Midtrans Snap payment of open-trip bookings: current Snap transaction, and when/how it was paid. */
class Payments extends Migration
{
    public function up()
    {
        $this->forge->addColumn('bookings', [
            'pay_attempt'     => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0, 'after' => 'balance_due', 'comment' => 'Jumlah transaksi Midtrans yang pernah dibuat; order_id = kode-attempt'],
            'pay_order_id'    => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true, 'after' => 'pay_attempt'],
            'pay_token'       => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true, 'after' => 'pay_order_id', 'comment' => 'Snap token yang masih bisa dipakai ulang'],
            'pay_token_until' => ['type' => 'DATETIME', 'null' => true, 'after' => 'pay_token'],
            'paid_at'         => ['type' => 'DATETIME', 'null' => true, 'after' => 'pay_token_until'],
            'pay_method'      => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true, 'after' => 'paid_at'],
            'pay_note'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'pay_method', 'comment' => 'Masalah pembayaran untuk owner, mis. dibayar setelah kedaluwarsa'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('bookings', ['pay_attempt', 'pay_order_id', 'pay_token', 'pay_token_until', 'paid_at', 'pay_method', 'pay_note']);
    }
}
