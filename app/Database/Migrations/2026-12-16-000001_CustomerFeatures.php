<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Itinerary, meeting point, gallery, English texts, requirements, DP/balance, promo codes,
 * participants, waiting list and reviews.
 */
class CustomerFeatures extends Migration
{
    public function up()
    {
        $this->forge->addColumn('packages', [
            'title_en'         => ['type' => 'VARCHAR', 'constraint' => 160, 'default' => '', 'after' => 'title'],
            'lodging_en'       => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => '', 'after' => 'lodging'],
            'includes_en'      => ['type' => 'TEXT', 'null' => true, 'after' => 'excludes'],
            'excludes_en'      => ['type' => 'TEXT', 'null' => true, 'after' => 'includes_en'],
            'itinerary'        => ['type' => 'TEXT', 'null' => true, 'comment' => 'JSON [{title,desc,titleEn,descEn}] per hari', 'after' => 'excludes_en'],
            'meeting_point'    => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => '', 'after' => 'itinerary'],
            'meeting_point_en' => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => '', 'after' => 'meeting_point'],
            'gallery'          => ['type' => 'TEXT', 'null' => true, 'comment' => 'JSON array of image paths', 'after' => 'meeting_point_en'],
        ]);
        $this->forge->addColumn('destinations', [
            'name_en'         => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => '', 'after' => 'name'],
            'country_en'      => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => '', 'after' => 'country'],
            'description_en'  => ['type' => 'TEXT', 'null' => true, 'after' => 'description'],
            'requirements'    => ['type' => 'TEXT', 'null' => true, 'comment' => 'Visa dan dokumen', 'after' => 'description_en'],
            'requirements_en' => ['type' => 'TEXT', 'null' => true, 'after' => 'requirements'],
        ]);
        $this->forge->addColumn('bookings', [
            'subtotal'    => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'after' => 'quote'],
            'discount'    => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'after' => 'subtotal'],
            'promo_code'  => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true, 'after' => 'discount'],
            'dp_amount'   => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'after' => 'total'],
            'expires_at'  => ['type' => 'DATETIME', 'null' => true, 'comment' => 'Batas bayar DP; lewat = kedaluwarsa', 'after' => 'dp_amount'],
            'balance_due' => ['type' => 'DATE', 'null' => true, 'comment' => 'Batas pelunasan', 'after' => 'expires_at'],
            'lang'        => ['type' => 'VARCHAR', 'constraint' => 2, 'default' => 'id', 'after' => 'note'],
        ]);
        $this->forge->addKey(['status', 'expires_at'], false, false, 'bookings_status_expires');
        $this->forge->processIndexes('bookings');

        $this->forge->addField([
            'code'        => ['type' => 'VARCHAR', 'constraint' => 30],
            'kind'        => ['type' => 'ENUM', 'constraint' => ['percent', 'fixed']],
            'value'       => ['type' => 'BIGINT', 'unsigned' => true],
            'valid_until' => ['type' => 'DATE', 'null' => true],
            'quota'       => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'comment' => 'NULL = tanpa batas'],
            'active'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('code');
        $this->forge->createTable('promos');

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'booking_id'      => ['type' => 'VARCHAR', 'constraint' => 16],
            'position'        => ['type' => 'SMALLINT', 'default' => 0],
            'full_name'       => ['type' => 'VARCHAR', 'constraint' => 120],
            'passport_no'     => ['type' => 'VARCHAR', 'constraint' => 20],
            'passport_expiry' => ['type' => 'DATE'],
            'birth_date'      => ['type' => 'DATE'],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('booking_id');
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('participants');

        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'package_id'   => ['type' => 'VARCHAR', 'constraint' => 40],
            'departure_id' => ['type' => 'VARCHAR', 'constraint' => 40],
            'title'        => ['type' => 'VARCHAR', 'constraint' => 160],
            'date'         => ['type' => 'DATE'],
            'qty'          => ['type' => 'INT', 'unsigned' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 120],
            'wa'           => ['type' => 'VARCHAR', 'constraint' => 30],
            'status'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'baru'],
            'lang'         => ['type' => 'VARCHAR', 'constraint' => 2, 'default' => 'id'],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('departure_id');
        $this->forge->createTable('waitlist');

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'booking_id' => ['type' => 'VARCHAR', 'constraint' => 16],
            'package_id' => ['type' => 'VARCHAR', 'constraint' => 40],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 80],
            'rating'     => ['type' => 'TINYINT', 'unsigned' => true],
            'body'       => ['type' => 'TEXT'],
            'approved'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('booking_id');
        $this->forge->addKey(['package_id', 'approved']);
        $this->forge->createTable('reviews');
    }

    public function down()
    {
        foreach (['reviews', 'waitlist', 'participants', 'promos'] as $t) {
            $this->forge->dropTable($t, true);
        }
        $this->forge->dropKey('bookings', 'bookings_status_expires');
        $this->forge->dropColumn('bookings', ['subtotal', 'discount', 'promo_code', 'dp_amount', 'expires_at', 'balance_due', 'lang']);
        $this->forge->dropColumn('destinations', ['name_en', 'country_en', 'description_en', 'requirements', 'requirements_en']);
        $this->forge->dropColumn('packages', ['title_en', 'lodging_en', 'includes_en', 'excludes_en', 'itinerary', 'meeting_point', 'meeting_point_en', 'gallery']);
    }
}
