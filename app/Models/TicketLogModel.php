<?php

namespace App\Models;

use CodeIgniter\Model;

class TicketLogModel extends Model
{
    protected $table            = 'ticket_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'ticket_id',
        'action',
        'actor',
        'note',
        'created_at',
    ];

    protected $useTimestamps = false;

    public function record(int $ticketId, string $action, string $actor, ?string $note = null): void
    {
        $this->insert([
            'ticket_id'  => $ticketId,
            'action'     => $action,
            'actor'      => $actor,
            'note'       => $note,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
