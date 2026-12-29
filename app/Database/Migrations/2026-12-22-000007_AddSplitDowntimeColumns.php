<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSplitDowntimeColumns extends Migration
{
    public function up()
    {
        $fieldsToAdd = [];

        if (! $this->db->fieldExists('downtime_repair_seconds', 'tickets')) {
            $fieldsToAdd['downtime_repair_seconds'] = [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'default'    => 0,
                'after'      => 'downtime',
            ];
        }

        if (! $this->db->fieldExists('downtime_sparepart_seconds', 'tickets')) {
            $fieldsToAdd['downtime_sparepart_seconds'] = [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'default'    => 0,
                'after'      => 'downtime_repair_seconds',
            ];
        }

        if (! $this->db->fieldExists('status_changed_at', 'tickets')) {
            $fieldsToAdd['status_changed_at'] = [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'downtime_sparepart_seconds',
            ];
        }

        if ($fieldsToAdd !== []) {
            $this->forge->addColumn('tickets', $fieldsToAdd);
        }

        // Inisialisasi status_changed_at untuk tiket aktif yang sudah ada sebelumnya
        $this->db->query(
            "UPDATE tickets
             SET status_changed_at = COALESCE(started_at, updated_at, created_at)
             WHERE status IN ('in_progress', 'waiting_sparepart')
               AND status_changed_at IS NULL"
        );
    }

    public function down()
    {
        foreach (['status_changed_at', 'downtime_sparepart_seconds', 'downtime_repair_seconds'] as $col) {
            if ($this->db->fieldExists($col, 'tickets')) {
                $this->forge->dropColumn('tickets', $col);
            }
        }
    }
}
