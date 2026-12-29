<?php

namespace App\Models;

use CodeIgniter\Model;

class ProgramRequestLogModel extends Model
{
    protected $table            = 'program_request_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'request_id',
        'action',
        'actor',
        'note',
        'created_at',
    ];

    protected $useTimestamps = false;

    public function record(int $requestId, string $action, string $actor, ?string $note = null): int
    {
        return (int) $this->insert([
            'request_id' => $requestId,
            'action'     => $action,
            'actor'      => $actor,
            'note'       => $note,
            'created_at' => date('Y-m-d H:i:s'),
        ], true);
    }
}
