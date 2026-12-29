<?php

namespace App\Database\Seeds;

use App\Models\TicketLogModel;
use App\Models\TicketModel;
use CodeIgniter\Database\Seeder;

class TicketSeeder extends Seeder
{
    public function run()
    {
        $ticketModel = new TicketModel();
        $logModel    = new TicketLogModel();

        if ($ticketModel->countAll() > 0) {
            return;
        }

        $today = date('Y-m-d');
        $dateCompact = str_replace('-', '', $today);
        $now = time();

        $samples = [
            [
                'ticket_code'         => "IT-{$dateCompact}-001",
                'queue_number'        => 'A-001',
                'queue_date'          => $today,
                'queue_seq'           => 1,
                'reporter_name'       => 'Budi Santoso',
                'employee_id'         => 'EMP-1042',
                'department'          => 'Warehouse / Gudang',
                'location'            => 'Gudang B - PC Admin Barcode 2',
                'contact_ext'         => 'Ext. 214',
                'category'            => 'Printer / Barcode Scanner',
                'priority'            => 'high',
                'subject'             => 'Printer label Zebra tidak mencetak barcode barang keluar',
                'description'         => 'Saat klik cetak surat jalan dan label palet dari ERP, antrian printer macet dan lampu indikator berkedip merah.',
                'status'              => 'completed',
                'handled_by'          => 'Andi (IT Support)',
                'root_cause_analysis' => 'Sensor gap kertas label kotor oleh debu gudang dan driver USB port berubah setelah kabel dicabut-pasang.',
                'resolution_steps'    => "1. Membersihkan sensor label dengan tisu alkohol.\n2. Melakukan kalibrasi media pada printer Zebra (tahan tombol Feed hingga 2 kedipan).\n3. Mengarahkan ulang port printer di Windows Devices & Printers ke USB002.\n4. Uji cetak 3 label palet berjalan normal.",
                'it_notes'            => 'Disarankan pembersihan rutin sensor printer gudang setiap 2 minggu.',
                'started_at'          => date('Y-m-d H:i:s', $now - 5400),
                'completed_at'        => date('Y-m-d H:i:s', $now - 4200),
                'created_at'          => date('Y-m-d H:i:s', $now - 6000),
                'updated_at'          => date('Y-m-d H:i:s', $now - 4200),
            ],
            [
                'ticket_code'         => "IT-{$dateCompact}-002",
                'queue_number'        => 'A-002',
                'queue_date'          => $today,
                'queue_seq'           => 2,
                'reporter_name'       => 'Siti Rahmawati',
                'employee_id'         => 'EMP-1188',
                'department'          => 'Produksi',
                'location'            => 'Line 3 - Komputer Input Output Produksi',
                'contact_ext'         => 'Ext. 109 / 0812-3456-7890',
                'category'            => 'Jaringan / Sinyal Lag',
                'priority'            => 'critical',
                'subject'             => 'Sinyal jaringan LAN sangat lag saat input hasil produksi',
                'description'         => 'Setiap kali operator menyimpan data output shift, loading bisa sampai 2 menit lalu kadang muncul timeout koneksi ke server.',
                'status'              => 'pending',
                'handled_by'          => null,
                'root_cause_analysis' => null,
                'resolution_steps'    => null,
                'it_notes'            => null,
                'started_at'          => null,
                'completed_at'        => null,
                'created_at'          => date('Y-m-d H:i:s', $now - 900),
                'updated_at'          => date('Y-m-d H:i:s', $now - 900),
            ],
            [
                'ticket_code'         => "IT-{$dateCompact}-003",
                'queue_number'        => 'A-003',
                'queue_date'          => $today,
                'queue_seq'           => 3,
                'reporter_name'       => 'Hendra Wijaya',
                'employee_id'         => 'EMP-1205',
                'department'          => 'QC / QA',
                'location'            => 'Lab QC Lantai 2 - PC Checksheet',
                'contact_ext'         => 'Ext. 305',
                'category'            => 'Program / Aplikasi Tidak Berjalan',
                'priority'            => 'high',
                'subject'             => 'Program QC Checksheet langsung menutup sendiri saat dibuka',
                'description'         => 'Setelah PC restart pagi ini, shortcut aplikasi QC diklik hanya muncul loading sebentar lalu tidak terbuka sama sekali.',
                'status'              => 'pending',
                'handled_by'          => null,
                'root_cause_analysis' => null,
                'resolution_steps'    => null,
                'it_notes'            => null,
                'started_at'          => null,
                'completed_at'        => null,
                'created_at'          => date('Y-m-d H:i:s', $now - 300),
                'updated_at'          => date('Y-m-d H:i:s', $now - 300),
            ],
        ];

        foreach ($samples as $sample) {
            $id = $ticketModel->insert($sample, true);
            $logModel->record((int) $id, 'created', $sample['reporter_name'], 'Tiket antrian dibuat oleh user.');
            if ($sample['status'] === 'completed') {
                $logModel->record((int) $id, 'completed', $sample['handled_by'], 'Tiket selesai ditangani dengan analisis & solusi.');
            }
        }
    }
}
