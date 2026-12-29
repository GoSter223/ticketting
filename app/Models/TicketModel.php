<?php

namespace App\Models;

use CodeIgniter\Model;

class TicketModel extends Model
{
    protected $table            = 'tickets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'ticket_code',
        'queue_number',
        'queue_date',
        'queue_seq',
        'reporter_name',
        'employee_id',
        'department',
        'location',
        'contact_ext',
        'category',
        'priority',
        'subject',
        'description',
        'attachment_path',
        'status',
        'handled_by',
        'root_cause_analysis',
        'resolution_steps',
        'it_notes',
        'started_at',
        'completed_at',
        'downtime',
        'downtime_repair_seconds',
        'downtime_sparepart_seconds',
        'status_changed_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public const DEPARTMENTS = [
        'Produksi',
        'QC / QA',
        'PPIC',
        'Warehouse / Gudang',
        'Engineering / Maintenance',
        'HRD & GA',
        'Finance & Accounting',
        'Purchasing',
        'Marketing / Sales',
        'Lainnya',
    ];

    public const CATEGORIES = [
        'Jaringan / Sinyal Lag',
        'Program / Aplikasi Tidak Berjalan',
        'Hardware / PC / Laptop',
        'Printer / Barcode Scanner',
        'Email / Akun / Login',
        'Server / ERP / Database',
        'CCTV / Absensi / Perangkat Pabrik',
        'Lainnya',
    ];

    public const PRIORITIES = [
        'low'      => 'Rendah',
        'normal'   => 'Normal',
        'high'     => 'Tinggi',
        'critical' => 'Kritis (Hambat Produksi)',
    ];

    /**
     * Generate nomor antrian harian (A-001, A-002, ...) dan kode tiket unik.
     */
    public function generateQueueIdentifiers(?string $date = null): array
    {
        $queueDate = $date ?? date('Y-m-d');
        $row = $this->selectMax('queue_seq')
            ->where('queue_date', $queueDate)
            ->first();

        $nextSeq     = ((int) ($row['queue_seq'] ?? 0)) + 1;
        $queueNumber = sprintf('A-%03d', $nextSeq);
        $ticketCode  = sprintf('IT-%s-%03d', str_replace('-', '', $queueDate), $nextSeq);

        // Pastikan unik jika pernah ada penghapusan manual
        while ($this->where('ticket_code', $ticketCode)->countAllResults() > 0) {
            $nextSeq++;
            $queueNumber = sprintf('A-%03d', $nextSeq);
            $ticketCode  = sprintf('IT-%s-%03d', str_replace('-', '', $queueDate), $nextSeq);
        }

        return [
            'queue_date'   => $queueDate,
            'queue_seq'    => $nextSeq,
            'queue_number' => $queueNumber,
            'ticket_code'  => $ticketCode,
        ];
    }

    /**
     * Ringkasan real-time untuk dashboard web & aplikasi desktop IT.
     */
    public function getSummary(): array
    {
        $today = date('Y-m-d');

        $pendingCount = $this->where('status', 'pending')->countAllResults();
        $inProgressCount = $this->where('status', 'in_progress')->countAllResults();
        $waitingSparepartCount = $this->where('status', 'waiting_sparepart')->countAllResults();
        $completedTodayCount = $this->where('status', 'completed')
            ->where('DATE(completed_at)', $today)
            ->countAllResults();
        $completedTotalCount = $this->where('status', 'completed')->countAllResults();
        $todayTotalCount = $this->where('queue_date', $today)->countAllResults();
        $totalAllCount = $this->countAll();

        $latest = $this->orderBy('id', 'DESC')->first();

        $currentHandling = $this->whereIn('status', ['in_progress', 'waiting_sparepart'])
            ->orderBy("FIELD(status, 'in_progress', 'waiting_sparepart')", '', false)
            ->orderBy('started_at', 'ASC')
            ->findAll(10);

        $waitingQueue = $this->where('status', 'pending')
            ->orderBy("FIELD(priority, 'critical', 'high', 'normal', 'low')", '', false)
            ->orderBy('id', 'ASC')
            ->findAll(10);

        // Rata-rata waktu penanganan hari ini (dalam menit)
        $avgQuery = $this->db->query(
            "SELECT AVG(TIMESTAMPDIFF(MINUTE, COALESCE(started_at, created_at), completed_at)) AS avg_minutes
             FROM tickets
             WHERE status = 'completed' AND completed_at IS NOT NULL"
        )->getRowArray();

        $avgMinutes = $avgQuery && $avgQuery['avg_minutes'] !== null
            ? (int) round((float) $avgQuery['avg_minutes'])
            : 0;

        return [
            'pending_count'           => $pendingCount,
            'in_progress_count'       => $inProgressCount,
            'waiting_sparepart_count' => $waitingSparepartCount,
            'handling_total_count'    => $inProgressCount + $waitingSparepartCount,
            'active_count'            => $pendingCount + $inProgressCount + $waitingSparepartCount,
            'completed_today_count'   => $completedTodayCount,
            'completed_total_count'   => $completedTotalCount,
            'total_all_count'         => $totalAllCount,
            'today_total_count'       => $todayTotalCount,
            'avg_handling_minutes'  => $avgMinutes,
            'latest_ticket_id'      => $latest ? (int) $latest['id'] : 0,
            'latest_ticket'         => $latest,
            'current_handling'      => $currentHandling,
            'waiting_queue'         => $waitingQueue,
            'server_time'           => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Hitung posisi antrian untuk tiket tertentu yang berstatus pending.
     */
    public function getQueuePosition(int $ticketId): int
    {
        $pending = $this->select('id')
            ->where('status', 'pending')
            ->orderBy("FIELD(priority, 'critical', 'high', 'normal', 'low')", '', false)
            ->orderBy('id', 'ASC')
            ->findAll();

        foreach ($pending as $idx => $row) {
            if ((int) $row['id'] === $ticketId) {
                return $idx + 1;
            }
        }

        return 0;
    }
}
