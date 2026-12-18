<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Wide background photo of a destination for the Destinasi page (empty = the wide version of its card photo). */
class DestinationBackground extends Migration
{
    public function up()
    {
        $this->forge->addColumn('destinations', [
            'bg_image' => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => '', 'after' => 'image'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('destinations', ['bg_image']);
    }
}
