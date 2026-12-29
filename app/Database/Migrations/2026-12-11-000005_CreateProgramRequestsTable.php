<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateProgramRequestsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'request_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'unique'     => true,
            ],
            'queue_number' => [
                'type'       => 'VARCHAR',
                'constraint' => 16,
            ],
            'queue_date' => [
                'type' => 'DATE',
            ],
            'queue_seq' => [
                'type'     => 'INT',
                'unsigned' => true,
                'default'  => 1,
            ],
            'reporter_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
            ],
            'department' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
            ],
            'location' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'default'    => '-',
            ],
            'program_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
            ],
            'program_purpose' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'detail' => [
                'type' => 'TEXT',
            ],
            'flowchart_path' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'flowchart_original_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['waiting', 'in_progress', 'delay', 'declined', 'completed'],
                'default'    => 'waiting',
            ],
            'handled_by' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => true,
            ],
            'it_notes' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'started_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'completed_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('status');
        $this->forge->addKey(['queue_date', 'queue_seq']);
        $this->forge->createTable('program_requests', true);

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'request_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'action' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'actor' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
            ],
            'note' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('request_id');
        $this->forge->addForeignKey('request_id', 'program_requests', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('program_request_logs', true);
    }

    public function down()
    {
        $this->forge->dropTable('program_request_logs', true);
        $this->forge->dropTable('program_requests', true);
    }
}
