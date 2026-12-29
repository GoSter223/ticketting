<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDowntimeColumn extends Migration
{
    public function up()
    {
        $fields = [
            'downtime' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'after'      => 'completed_at',
            ],
        ];

        $this->forge->addColumn('tickets', $fields);
    }

    public function down()
    {
        $this->forge->dropColumn('tickets', 'downtime');
    }
}
