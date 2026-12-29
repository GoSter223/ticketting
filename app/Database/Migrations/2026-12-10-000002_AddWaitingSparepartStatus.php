<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddWaitingSparepartStatus extends Migration
{
    public function up()
    {
        $this->db->query(
            "ALTER TABLE `tickets` MODIFY COLUMN `status` ENUM('pending','in_progress','waiting_sparepart','completed','cancelled') NOT NULL DEFAULT 'pending'"
        );
    }

    public function down()
    {
        $this->db->query(
            "UPDATE `tickets` SET `status` = 'in_progress' WHERE `status` = 'waiting_sparepart'"
        );
        $this->db->query(
            "ALTER TABLE `tickets` MODIFY COLUMN `status` ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending'"
        );
    }
}
