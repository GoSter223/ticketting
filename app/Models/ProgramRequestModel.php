<?php

namespace App\Models;

use CodeIgniter\Model;

class ProgramRequestModel extends Model
{
    protected $table            = 'program_requests';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'request_code',
        'queue_number',
        'queue_date',
        'queue_seq',
        'reporter_name',
        'department',
        'location',
        'program_name',
        'program_purpose',
        'detail',
        'flowchart_path',
        'flowchart_original_name',
        'status',
        'handled_by',
        'it_notes',
        'started_at',
        'completed_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public const STATUS_LABELS = [
        'waiting'     => 'Waiting',
        'in_progress' => 'In Progress',
        'delay'       => 'Delay',
        'declined'    => 'Declined',
        'completed'   => 'OK',
    ];

    /**
     * Generate nomor antrian harian Request Program (P-001, P-002, ...) dan kode unik.
     */
    public function generateQueueIdentifiers(?string $date = null): array
    {
        $queueDate = $date ?? date('Y-m-d');
        $row = $this->selectMax('queue_seq')
            ->where('queue_date', $queueDate)
            ->first();

        $nextSeq     = ((int) ($row['queue_seq'] ?? 0)) + 1;
        $queueNumber = sprintf('P-%03d', $nextSeq);
        $requestCode = sprintf('REQ-%s-%03d', str_replace('-', '', $queueDate), $nextSeq);

        while ($this->where('request_code', $requestCode)->countAllResults() > 0) {
            $nextSeq++;
            $queueNumber = sprintf('P-%03d', $nextSeq);
            $requestCode = sprintf('REQ-%s-%03d', str_replace('-', '', $queueDate), $nextSeq);
        }

        return [
            'queue_date'   => $queueDate,
            'queue_seq'    => $nextSeq,
            'queue_number' => $queueNumber,
            'request_code' => $requestCode,
        ];
    }

    /**
     * Ringkasan real-time untuk papan Request Program web & aplikasi desktop IT.
     */
    public function getSummary(): array
    {
        $today = date('Y-m-d');

        $waitingCount        = $this->where('status', 'waiting')->countAllResults();
        $inProgressCount     = $this->where('status', 'in_progress')->countAllResults();
        $delayCount          = $this->where('status', 'delay')->countAllResults();
        $declinedCount       = $this->where('status', 'declined')->countAllResults();
        $completedTotalCount = $this->where('status', 'completed')->countAllResults();
        $completedTodayCount = $this->where('status', 'completed')
            ->where('DATE(completed_at)', $today)
            ->countAllResults();
        $totalAllCount = $this->countAll();

        $latest = $this->orderBy('id', 'DESC')->first();

        $currentWorking = $this->whereIn('status', ['in_progress', 'delay'])
            ->orderBy("FIELD(status, 'in_progress', 'delay')", '', false)
            ->orderBy('updated_at', 'DESC')
            ->findAll(10);

        $waitingQueue = $this->where('status', 'waiting')
            ->orderBy('id', 'ASC')
            ->findAll(10);

        $recentFinished = $this->whereIn('status', ['completed', 'declined'])
            ->orderBy('updated_at', 'DESC')
            ->findAll(8);

        return [
            'waiting_count'         => $waitingCount,
            'in_progress_count'     => $inProgressCount,
            'delay_count'           => $delayCount,
            'declined_count'        => $declinedCount,
            'completed_today_count' => $completedTodayCount,
            'completed_total_count' => $completedTotalCount,
            'total_all_count'       => $totalAllCount,
            'active_count'          => $waitingCount + $inProgressCount + $delayCount,
            'latest_request_id'     => $latest ? (int) $latest['id'] : 0,
            'current_working'       => $currentWorking,
            'waiting_queue'         => $waitingQueue,
            'recent_finished'       => $recentFinished,
            'server_time'           => date('Y-m-d H:i:s'),
        ];
    }

    public function getQueuePosition(int $requestId): int
    {
        $waiting = $this->select('id')
            ->where('status', 'waiting')
            ->orderBy('id', 'ASC')
            ->findAll();

        foreach ($waiting as $idx => $row) {
            if ((int) $row['id'] === $requestId) {
                return $idx + 1;
            }
        }

        return 0;
    }
}
