<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\DowntimeCalculator;
use App\Libraries\SimpleXlsxWriter;
use App\Models\TicketLogModel;
use App\Models\TicketModel;
use CodeIgniter\HTTP\ResponseInterface;

class TicketApiController extends BaseController
{
    protected TicketModel $tickets;
    protected TicketLogModel $logs;

    public function __construct()
    {
        $this->tickets = new TicketModel();
        $this->logs    = new TicketLogModel();
    }

    /**
     * GET /api/health
     * Cek konektivitas server CI4 & database MySQL dari aplikasi desktop.
     */
    public function health(): ResponseInterface
    {
        try {
            $total = $this->tickets->countAll();

            return $this->response->setJSON([
                'status'        => 'ok',
                'service'       => 'Ticketting API',
                'server_time'   => date('Y-m-d H:i:s'),
                'total_tickets' => $total,
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => 'Gagal terhubung ke database: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * GET /api/tickets/summary?since_id=0
     * Endpoint ringan untuk polling real-time aplikasi desktop Windows 11:
     * - Menghitung jumlah permintaan aktif untuk badge lingkaran biru di taskbar
     * - Mengembalikan tiket baru (id > since_id) untuk memicu notifikasi Windows 11
     */
    public function summary(): ResponseInterface
    {
        $summary = $this->tickets->getSummary();
        $sinceId = (int) ($this->request->getGet('since_id') ?? 0);

        $now = date('Y-m-d H:i:s');
        $newTickets = [];
        if ($sinceId > 0) {
            $newTickets = $this->tickets
                ->where('id >', $sinceId)
                ->whereIn('status', ['pending', 'in_progress', 'waiting_sparepart'])
                ->orderBy('id', 'ASC')
                ->findAll(20);

            foreach ($newTickets as &$t) {
                $t['attachment_url'] = $this->buildAttachmentUrl($t['attachment_path'] ?? null);
                $t = DowntimeCalculator::enrichTicket($t, $now);
            }
            unset($t);
        }

        if (! empty($summary['current_handling']) && is_array($summary['current_handling'])) {
            foreach ($summary['current_handling'] as &$h) {
                $h = DowntimeCalculator::enrichTicket($h, $now);
            }
            unset($h);
        }

        $summary['is_within_working_hours'] = DowntimeCalculator::isWorkingTime($now);
        $summary['new_tickets'] = $newTickets;

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $summary,
        ]);
    }

    /**
     * GET /api/tickets
     * Daftar tiket dengan filter status, kategori, prioritas, tanggal, pencarian.
     */
    public function index(): ResponseInterface
    {
        $status   = trim((string) ($this->request->getGet('status') ?? 'active'));
        $category = trim((string) ($this->request->getGet('category') ?? ''));
        $priority = trim((string) ($this->request->getGet('priority') ?? ''));
        $search   = trim((string) ($this->request->getGet('search') ?? ''));
        $date     = trim((string) ($this->request->getGet('date') ?? ''));
        $limit    = (int) ($this->request->getGet('limit') ?? 100);
        $limit    = max(1, min(2000, $limit));

        $builder = $this->tickets;

        if ($status === 'active') {
            $builder = $builder->whereIn('status', ['pending', 'in_progress', 'waiting_sparepart']);
        } elseif (in_array($status, ['pending', 'in_progress', 'waiting_sparepart', 'completed', 'cancelled'], true)) {
            $builder = $builder->where('status', $status);
        }

        if ($category !== '') {
            $builder = $builder->where('category', $category);
        }

        if ($priority !== '' && in_array($priority, ['low', 'normal', 'high', 'critical'], true)) {
            $builder = $builder->where('priority', $priority);
        }

        if ($date !== '') {
            $builder = $builder->where('queue_date', $date);
        }

        if ($search !== '') {
            $builder = $builder->groupStart()
                ->like('ticket_code', $search)
                ->orLike('queue_number', $search)
                ->orLike('reporter_name', $search)
                ->orLike('department', $search)
                ->orLike('location', $search)
                ->orLike('subject', $search)
                ->orLike('description', $search)
                ->orLike('root_cause_analysis', $search)
                ->orLike('resolution_steps', $search)
                ->groupEnd();
        }

        if ($status === 'completed') {
            $builder = $builder->orderBy('completed_at', 'DESC')->orderBy('id', 'DESC');
        } elseif ($status === 'all') {
            $builder = $builder->orderBy('id', 'DESC');
        } else {
            // Prioritaskan Waiting, On Repair, Waiting Sparepart & urgensi Urgent dulu
            $builder = $builder
                ->orderBy("FIELD(status, 'pending', 'in_progress', 'waiting_sparepart', 'completed', 'cancelled')", '', false)
                ->orderBy("FIELD(priority, 'critical', 'high', 'normal', 'low')", '', false)
                ->orderBy('id', 'ASC');
        }

        $items = $builder->findAll($limit);

        $now = date('Y-m-d H:i:s');
        foreach ($items as &$item) {
            $item['attachment_url'] = $this->buildAttachmentUrl($item['attachment_path'] ?? null);
            $item = DowntimeCalculator::enrichTicket($item, $now);
        }
        unset($item);

        return $this->response->setJSON([
            'status' => 'ok',
            'count'  => count($items),
            'data'   => $items,
        ]);
    }

    /**
     * GET /api/tickets/(:num)
     * Detail lengkap 1 tiket beserta log aktivitas.
     */
    public function show(int $id): ResponseInterface
    {
        $ticket = $this->tickets->find($id);
        if (! $ticket) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Tiket tidak ditemukan.',
            ]);
        }

        $ticket['attachment_url'] = $this->buildAttachmentUrl($ticket['attachment_path'] ?? null);
        $ticket = DowntimeCalculator::enrichTicket($ticket);
        $ticket['queue_position'] = $ticket['status'] === 'pending'
            ? $this->tickets->getQueuePosition((int) $ticket['id'])
            : 0;

        $logs = $this->logs
            ->where('ticket_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();

        $ticket['logs'] = $logs;

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $ticket,
        ]);
    }

    /**
     * POST /api/tickets
     * Buat tiket baru via JSON API.
     */
    public function create(): ResponseInterface
    {
        $payload = $this->getPayload();

        $reporterName = trim((string) ($payload['reporter_name'] ?? ''));
        $department   = trim((string) ($payload['department'] ?? ''));
        $description  = trim((string) ($payload['description'] ?? ''));
        $location     = trim((string) ($payload['location'] ?? '')) ?: '-';
        $category     = trim((string) ($payload['category'] ?? '')) ?: \App\Controllers\PortalController::detectCategory($description);
        $priority     = trim((string) ($payload['priority'] ?? 'normal'));
        $subject      = trim((string) ($payload['subject'] ?? '')) ?: \App\Controllers\PortalController::makeSubjectFromDescription($description);

        $errors = [];
        if ($reporterName === '') {
            $errors['reporter_name'] = 'Nama wajib diisi.';
        }
        if ($department === '') {
            $errors['department'] = 'Departemen wajib diisi.';
        }
        if ($description === '') {
            $errors['description'] = 'Permasalahan wajib diisi.';
        }
        if (! in_array($priority, ['low', 'normal', 'high', 'critical'], true)) {
            $priority = 'normal';
        }

        if ($errors !== []) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'Data tiket belum lengkap.',
                'errors'  => $errors,
            ]);
        }

        $ids = $this->tickets->generateQueueIdentifiers();

        $ticketData = [
            'ticket_code'   => $ids['ticket_code'],
            'queue_number'  => $ids['queue_number'],
            'queue_date'    => $ids['queue_date'],
            'queue_seq'     => $ids['queue_seq'],
            'reporter_name' => $reporterName,
            'employee_id'   => trim((string) ($payload['employee_id'] ?? '')) ?: null,
            'department'    => $department,
            'location'      => $location,
            'contact_ext'   => trim((string) ($payload['contact_ext'] ?? '')) ?: null,
            'category'      => $category,
            'priority'      => $priority,
            'subject'       => $subject,
            'description'   => $description,
            'status'        => 'pending',
        ];

        $newId = (int) $this->tickets->insert($ticketData, true);
        $this->logs->record($newId, 'created', $reporterName, 'Tiket dibuat melalui API.');

        $created = $this->tickets->find($newId);

        return $this->response->setStatusCode(201)->setJSON([
            'status'  => 'ok',
            'message' => 'Tiket antrian berhasil dibuat.',
            'data'    => $created,
        ]);
    }

    /**
     * POST /api/tickets/(:num)/start
     * IT Support mulai menangani antrian (status -> in_progress).
     */
    public function start(int $id): ResponseInterface
    {
        $ticket = $this->tickets->find($id);
        if (! $ticket) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Tiket tidak ditemukan.',
            ]);
        }

        if (($ticket['status'] ?? '') === 'completed') {
            return $this->lockedCompletedResponse();
        }

        $payload   = $this->getPayload();
        $handledBy = trim((string) ($payload['handled_by'] ?? 'IT Support'));
        if ($handledBy === '') {
            $handledBy = 'IT Support';
        }

        $now = date('Y-m-d H:i:s');
        $dtState = $this->bankDowntimeForTransition($ticket, $now);

        $this->tickets->update($id, array_merge($dtState, [
            'status'     => 'in_progress',
            'handled_by' => $handledBy,
            'started_at' => $ticket['started_at'] ?: $now,
        ]));

        $this->logs->record($id, 'started', $handledBy, 'IT Support mulai menangani keluhan ini.');

        $updated = $this->tickets->find($id);
        $updated['attachment_url'] = $this->buildAttachmentUrl($updated['attachment_path'] ?? null);
        $updated = DowntimeCalculator::enrichTicket($updated, $now);

        return $this->response->setJSON([
            'status'  => 'ok',
            'message' => 'Status tiket diubah menjadi Sedang Diproses.',
            'data'    => $updated,
        ]);
    }

    /**
     * POST /api/tickets/(:num)/complete
     * IT Support menandai tiket SELESAI dan memasukkan hasil analisis permasalahan + cara mengatasinya.
     */
    public function complete(int $id): ResponseInterface
    {
        $ticket = $this->tickets->find($id);
        if (! $ticket) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Tiket tidak ditemukan.',
            ]);
        }

        if (($ticket['status'] ?? '') === 'completed') {
            return $this->lockedCompletedResponse();
        }

        $payload   = $this->getPayload();
        $handledBy = trim((string) ($payload['handled_by'] ?? ($ticket['handled_by'] ?? 'IT Support')));
        $analysis  = trim((string) ($payload['root_cause_analysis'] ?? ''));
        $steps     = trim((string) ($payload['resolution_steps'] ?? ''));
        $notes     = trim((string) ($payload['it_notes'] ?? ''));

        $errors = [];
        if ($analysis === '') {
            $errors['root_cause_analysis'] = 'Hasil analisis permasalahan wajib diisi.';
        }
        if ($steps === '') {
            $errors['resolution_steps'] = 'Cara mengatasinya / langkah solusi wajib diisi.';
        }

        if ($errors !== []) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'Harap isi hasil analisis permasalahan dan cara mengatasinya.',
                'errors'  => $errors,
            ]);
        }

        if ($handledBy === '') {
            $handledBy = 'IT Support';
        }

        $now     = date('Y-m-d H:i:s');
        $dtState = $this->bankDowntimeForTransition($ticket, $now);

        $this->tickets->update($id, array_merge($dtState, [
            'status'              => 'completed',
            'handled_by'          => $handledBy,
            'root_cause_analysis' => $analysis,
            'resolution_steps'    => $steps,
            'it_notes'            => $notes !== '' ? $notes : null,
            'started_at'          => $ticket['started_at'] ?: $now,
            'completed_at'        => $now,
        ]));

        $this->logs->record(
            $id,
            'completed',
            $handledBy,
            'Tiket diselesaikan. Analisis & cara mengatasi telah disimpan.'
        );

        $updated = $this->tickets->find($id);
        $updated['attachment_url'] = $this->buildAttachmentUrl($updated['attachment_path'] ?? null);
        $updated = DowntimeCalculator::enrichTicket($updated, $now);
        $updated['logs'] = $this->logs
            ->where('ticket_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();

        return $this->response->setJSON([
            'status'  => 'ok',
            'message' => 'Tiket berhasil ditandai selesai (OK) beserta hasil analisis dan solusi.',
            'data'    => $updated,
        ]);
    }

    /**
     * POST /api/tickets/(:num)/status
     * Ubah status penanganan tiket secara langsung:
     * - pending           : Waiting (default saat tiket pertama kali masuk)
     * - in_progress       : On Repair
     * - waiting_sparepart : Waiting Sparepart
     * - completed         : OK (wajib isi analisis & cara mengatasi)
     */
    public function updateStatus(int $id): ResponseInterface
    {
        $ticket = $this->tickets->find($id);
        if (! $ticket) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Tiket tidak ditemukan.',
            ]);
        }

        if (($ticket['status'] ?? '') === 'completed') {
            return $this->lockedCompletedResponse();
        }

        $payload   = $this->getPayload();
        $newStatus = trim((string) ($payload['status'] ?? ''));

        $allowed = ['pending', 'in_progress', 'waiting_sparepart', 'completed'];
        if (! in_array($newStatus, $allowed, true)) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'Status penanganan tidak valid. Pilih: pending (Waiting), in_progress (On Repair), waiting_sparepart (Waiting Sparepart), atau completed (OK).',
            ]);
        }

        if ($newStatus === 'completed') {
            return $this->complete($id);
        }

        $handledBy = trim((string) ($payload['handled_by'] ?? ($ticket['handled_by'] ?? '')));
        $analysis  = array_key_exists('root_cause_analysis', $payload)
            ? trim((string) $payload['root_cause_analysis'])
            : ($ticket['root_cause_analysis'] ?? null);
        $steps     = array_key_exists('resolution_steps', $payload)
            ? trim((string) $payload['resolution_steps'])
            : ($ticket['resolution_steps'] ?? null);
        $notes     = array_key_exists('it_notes', $payload)
            ? trim((string) $payload['it_notes'])
            : ($ticket['it_notes'] ?? null);

        $now     = date('Y-m-d H:i:s');
        $dtState = $this->bankDowntimeForTransition($ticket, $now);

        $updateData = array_merge($dtState, [
            'status'              => $newStatus,
            'root_cause_analysis' => $analysis !== '' ? $analysis : null,
            'resolution_steps'    => $steps !== '' ? $steps : null,
            'it_notes'            => $notes !== '' ? $notes : null,
            'completed_at'        => null,
        ]);

        if ($newStatus === 'pending') {
            $updateData['handled_by'] = $handledBy !== '' ? $handledBy : null;
        } else {
            $updateData['handled_by'] = $handledBy !== '' ? $handledBy : 'IT Support';
            $updateData['started_at'] = $ticket['started_at'] ?: $now;
        }

        $this->tickets->update($id, $updateData);

        $labelMap = [
            'pending'           => 'Waiting',
            'in_progress'       => 'On Repair',
            'waiting_sparepart' => 'Waiting Sparepart',
        ];
        $statusText = $labelMap[$newStatus] ?? $newStatus;
        $actor      = $updateData['handled_by'] ?: 'IT Support';
        $logNote    = 'Status penanganan diubah menjadi ' . $statusText . '.';
        if ($notes !== null && $notes !== '') {
            $logNote .= ' Catatan: ' . $notes;
        }
        $this->logs->record($id, $newStatus, $actor, $logNote);

        $updated = $this->tickets->find($id);
        $updated['attachment_url'] = $this->buildAttachmentUrl($updated['attachment_path'] ?? null);
        $updated = DowntimeCalculator::enrichTicket($updated, $now);
        $updated['logs'] = $this->logs
            ->where('ticket_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();

        return $this->response->setJSON([
            'status'  => 'ok',
            'message' => "Status penanganan diubah menjadi {$statusText}.",
            'data'    => $updated,
        ]);
    }

    /**
     * POST /api/tickets/(:num)/reopen
     * Buka kembali tiket (ditolak jika tiket sudah selesai / status OK).
     */
    public function reopen(int $id): ResponseInterface
    {
        $ticket = $this->tickets->find($id);
        if (! $ticket) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Tiket tidak ditemukan.',
            ]);
        }

        if (($ticket['status'] ?? '') === 'completed') {
            return $this->lockedCompletedResponse();
        }

        $payload   = $this->getPayload();
        $handledBy = trim((string) ($payload['handled_by'] ?? 'IT Support'));
        $reason    = trim((string) ($payload['reason'] ?? 'Tiket dibuka kembali oleh IT Support.'));

        $now     = date('Y-m-d H:i:s');
        $dtState = $this->bankDowntimeForTransition($ticket, $now);

        $this->tickets->update($id, array_merge($dtState, [
            'status'       => 'in_progress',
            'completed_at' => null,
            'handled_by'   => $handledBy !== '' ? $handledBy : ($ticket['handled_by'] ?? 'IT Support'),
        ]));

        $this->logs->record($id, 'reopened', $handledBy ?: 'IT Support', $reason);

        $updated = $this->tickets->find($id);
        $updated = DowntimeCalculator::enrichTicket($updated, $now);

        return $this->response->setJSON([
            'status'  => 'ok',
            'message' => 'Tiket dibuka kembali ke status Sedang Diproses.',
            'data'    => $updated,
        ]);
    }

    /**
     * DELETE /api/tickets/(:num) atau POST /api/tickets/(:num)/delete
     * Hapus 1 tiket antrian yang belum selesai (tiket status OK / completed terkunci permanen).
     */
    public function delete(int $id): ResponseInterface
    {
        $ticket = $this->tickets->find($id);
        if (! $ticket) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Tiket tidak ditemukan.',
            ]);
        }

        if (($ticket['status'] ?? '') === 'completed') {
            return $this->lockedCompletedResponse();
        }

        $this->removeAttachmentFile($ticket['attachment_path'] ?? null);
        $this->tickets->delete($id);

        return $this->response->setJSON([
            'status'        => 'ok',
            'message'       => sprintf('Antrian %s (%s) berhasil dihapus.', $ticket['queue_number'], $ticket['ticket_code']),
            'deleted_id'    => $id,
            'deleted_count' => 1,
        ]);
    }

    /**
     * POST /api/tickets/bulk-delete
     * Hapus massal antrian aktif berdasarkan status (tiket OK/completed terkunci permanen):
     * - pending           : Antrian Waiting
     * - in_progress       : Antrian On Repair
     * - waiting_sparepart : Antrian Waiting Sparepart
     * - active            : Semua antrian belum selesai (Waiting + On Repair + Waiting Sparepart)
     */
    public function bulkDelete(): ResponseInterface
    {
        $payload = $this->getPayload();
        $scope   = trim((string) ($payload['scope'] ?? ''));

        if (in_array($scope, ['completed', 'all'], true)) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Tiket yang sudah selesai (OK) terkunci permanen dan tidak dapat dihapus.',
            ]);
        }

        $allowedScopes = ['pending', 'in_progress', 'waiting_sparepart', 'active'];
        if (! in_array($scope, $allowedScopes, true)) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'Scope hapus tidak valid. Gunakan: pending, in_progress, waiting_sparepart, atau active.',
            ]);
        }

        $builder = $this->tickets;
        if ($scope === 'active') {
            $builder = $builder->whereIn('status', ['pending', 'in_progress', 'waiting_sparepart']);
        } else {
            $builder = $builder->where('status', $scope);
        }

        $targets = $builder->findAll();
        $count   = count($targets);

        if ($count === 0) {
            return $this->response->setJSON([
                'status'        => 'ok',
                'message'       => 'Tidak ada antrian yang cocok untuk dihapus.',
                'scope'         => $scope,
                'deleted_count' => 0,
            ]);
        }

        $ids = [];
        foreach ($targets as $row) {
            $ids[] = (int) $row['id'];
            $this->removeAttachmentFile($row['attachment_path'] ?? null);
        }

        $this->tickets->whereIn('id', $ids)->delete();

        $scopeLabel = [
            'pending'           => 'Waiting',
            'in_progress'       => 'On Repair',
            'waiting_sparepart' => 'Waiting Sparepart',
            'active'            => 'semua yang belum selesai (Waiting, On Repair, Waiting Sparepart)',
        ][$scope];

        return $this->response->setJSON([
            'status'        => 'ok',
            'message'       => sprintf('%d antrian (%s) berhasil dihapus.', $count, $scopeLabel),
            'scope'         => $scope,
            'deleted_count' => $count,
        ]);
    }

    /**
     * GET /api/knowledge-base?q=...
     * Cari arsip analisis permasalahan & cara mengatasinya dari tiket yang sudah selesai.
     */
    public function knowledgeBase(): ResponseInterface
    {
        $q        = trim((string) ($this->request->getGet('q') ?? ''));
        $category = trim((string) ($this->request->getGet('category') ?? ''));

        $builder = $this->tickets
            ->where('status', 'completed')
            ->where('root_cause_analysis IS NOT NULL', null, false);

        if ($category !== '') {
            $builder = $builder->where('category', $category);
        }

        if ($q !== '') {
            $builder = $builder->groupStart()
                ->like('subject', $q)
                ->orLike('description', $q)
                ->orLike('category', $q)
                ->orLike('root_cause_analysis', $q)
                ->orLike('resolution_steps', $q)
                ->groupEnd();
        }

        $rows = $builder
            ->orderBy('completed_at', 'DESC')
            ->findAll(100);

        return $this->response->setJSON([
            'status' => 'ok',
            'count'  => count($rows),
            'data'   => $rows,
        ]);
    }

    /**
     * GET /api/tickets/export?format=xlsx|csv&status=all
     * Export laporan tiket, analisis masalah, waktu penanganan & downtime:
     * - Default (format=xlsx): file Microsoft Excel (.xlsx) asli, rapi untuk region Indonesia maupun internasional.
     * - Opsional (format=csv): file CSV UTF-8 BOM dengan pemisah titik koma (;) sesuai region Indonesia.
     */
    public function exportCsv(): ResponseInterface
    {
        $status = trim((string) ($this->request->getGet('status') ?? 'all'));
        $format = strtolower(trim((string) ($this->request->getGet('format') ?? 'xlsx')));
        $builder = $this->tickets;

        if (in_array($status, ['pending', 'in_progress', 'waiting_sparepart', 'completed', 'cancelled'], true)) {
            $builder = $builder->where('status', $status);
        }

        $rows = $builder->orderBy('id', 'DESC')->findAll(2000);

        $statusExportMap = [
            'pending'           => 'Waiting',
            'in_progress'       => 'On Repair',
            'waiting_sparepart' => 'Waiting Sparepart',
            'completed'         => 'OK',
            'cancelled'         => 'Dibatalkan',
        ];

        $priorityExportMap = [
            'critical' => 'Urgent',
            'high'     => 'Tinggi',
            'normal'   => 'Tidak Urgent',
            'low'      => 'Rendah',
        ];

        $columns = [
            ['label' => 'No', 'width' => 6, 'align' => 'center', 'type' => 'number'],
            ['label' => 'Kode Tiket', 'width' => 19, 'align' => 'center'],
            ['label' => 'No Antrian', 'width' => 12, 'align' => 'center'],
            ['label' => 'Tanggal', 'width' => 13, 'align' => 'center'],
            ['label' => 'Status', 'width' => 18, 'align' => 'center'],
            ['label' => 'Urgensi', 'width' => 14, 'align' => 'center'],
            ['label' => 'Nama Pelapor', 'width' => 20, 'align' => 'left'],
            ['label' => 'Departemen', 'width' => 20, 'align' => 'left'],
            ['label' => 'Kategori', 'width' => 28, 'align' => 'left'],
            ['label' => 'Permasalahan', 'width' => 38, 'align' => 'left'],
            ['label' => 'Teknisi IT', 'width' => 18, 'align' => 'left'],
            ['label' => 'Hasil Analisis Permasalahan', 'width' => 36, 'align' => 'left'],
            ['label' => 'Cara Mengatasinya', 'width' => 38, 'align' => 'left'],
            ['label' => 'Catatan IT', 'width' => 26, 'align' => 'left'],
            ['label' => 'Waktu Antrian Dibuat', 'width' => 21, 'align' => 'center'],
            ['label' => 'Waktu Mulai Penanganan', 'width' => 21, 'align' => 'center'],
            ['label' => 'Waktu Selesai Penanganan', 'width' => 21, 'align' => 'center'],
            ['label' => 'Downtime On Repair', 'width' => 20, 'align' => 'center'],
            ['label' => 'Downtime Waiting Sparepart', 'width' => 24, 'align' => 'center'],
            ['label' => 'Total Downtime', 'width' => 18, 'align' => 'center'],
        ];

        $now        = date('Y-m-d H:i:s');
        $exportRows = [];
        foreach ($rows as $idx => $row) {
            $row = DowntimeCalculator::enrichTicket($row, $now);
            $exportRows[] = [
                $idx + 1,
                (string) ($row['ticket_code'] ?? ''),
                (string) ($row['queue_number'] ?? ''),
                $this->formatDateId($row['queue_date'] ?? null),
                $statusExportMap[$row['status']] ?? (string) ($row['status'] ?? ''),
                $priorityExportMap[$row['priority']] ?? (string) ($row['priority'] ?? ''),
                (string) ($row['reporter_name'] ?? ''),
                (string) ($row['department'] ?? ''),
                (string) ($row['category'] ?? ''),
                (string) ($row['description'] ?? ''),
                (string) ($row['handled_by'] ?? ''),
                (string) ($row['root_cause_analysis'] ?? ''),
                (string) ($row['resolution_steps'] ?? ''),
                (string) ($row['it_notes'] ?? ''),
                $this->formatDateTimeId($row['created_at'] ?? null),
                $this->formatDateTimeId($row['started_at'] ?? null),
                $this->formatDateTimeId($row['completed_at'] ?? null),
                (string) ($row['downtime_repair_label'] ?? '0 mnt'),
                (string) ($row['downtime_sparepart_label'] ?? '0 mnt'),
                (string) ($row['downtime_total_label'] ?? '0 mnt'),
            ];
        }

        if ($format === 'csv') {
            $stream = fopen('php://temp', 'r+');
            // UTF-8 BOM + delimiter ';' sesuai setting Regional Indonesia di Excel
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, array_column($columns, 'label'), ';');

            foreach ($exportRows as $dataRow) {
                fputcsv($stream, $dataRow, ';');
            }

            rewind($stream);
            $csv = stream_get_contents($stream);
            fclose($stream);

            $filename = 'laporan-tiket-it-' . date('Ymd-His') . '.csv';

            return $this->response
                ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
                ->setBody($csv);
        }

        $writer = new SimpleXlsxWriter();
        $exportedAt = date('d/m/Y H:i') . ' WIB';
        $subtitle = sprintf('Diekspor pada: %s  •  Total Data: %d tiket', $exportedAt, count($exportRows));
        $xlsxBinary = $writer->build(
            'Laporan Tiket IT',
            'LAPORAN TIKET & PENANGANAN IT SUPPORT',
            $subtitle,
            $columns,
            $exportRows
        );

        $filename = 'laporan-tiket-it-' . date('Ymd-His') . '.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($xlsxBinary))
            ->setBody($xlsxBinary);
    }

    private function formatDateId(?string $date): string
    {
        if (! $date) {
            return '';
        }

        $ts = strtotime($date);
        return $ts !== false ? date('d/m/Y', $ts) : $date;
    }

    private function formatDateTimeId(?string $datetime): string
    {
        if (! $datetime) {
            return '';
        }

        $ts = strtotime($datetime);
        return $ts !== false ? date('d/m/Y H:i:s', $ts) : $datetime;
    }

    private function bankDowntimeForTransition(array $ticket, string $now): array
    {
        $calc = DowntimeCalculator::calculateAccumulated($ticket, $now);

        return [
            'downtime_repair_seconds'    => $calc['repair_seconds'],
            'downtime_sparepart_seconds' => $calc['sparepart_seconds'],
            'downtime'                   => DowntimeCalculator::formatSummary($calc['repair_seconds'], $calc['sparepart_seconds']),
            'status_changed_at'          => $now,
        ];
    }

    private function lockedCompletedResponse(): ResponseInterface
    {
        return $this->response->setStatusCode(403)->setJSON([
            'status'  => 'error',
            'message' => 'Tiket ini sudah selesai (status OK) dan terkunci permanen, tidak dapat diubah atau dihapus lagi.',
        ]);
    }

    private function getPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }

        $post = $this->request->getPost();
        return is_array($post) ? $post : [];
    }

    private function buildAttachmentUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return base_url(ltrim($path, '/'));
    }

    private function removeAttachmentFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        $fullPath = FCPATH . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($path, '/\\'));
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
