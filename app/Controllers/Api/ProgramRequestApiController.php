<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\SimpleXlsxWriter;
use App\Models\ProgramRequestLogModel;
use App\Models\ProgramRequestModel;
use CodeIgniter\HTTP\ResponseInterface;

class ProgramRequestApiController extends BaseController
{
    protected ProgramRequestModel $requests;
    protected ProgramRequestLogModel $logs;

    public function __construct()
    {
        $this->requests = new ProgramRequestModel();
        $this->logs     = new ProgramRequestLogModel();
    }

    /**
     * GET /api/program-requests/summary?since_id=0
     * Polling real-time untuk aplikasi desktop IT Support.
     */
    public function summary(): ResponseInterface
    {
        $summary = $this->requests->getSummary();
        $sinceId = (int) ($this->request->getGet('since_id') ?? 0);

        $newRequests = [];
        if ($sinceId > 0) {
            $newRequests = $this->requests
                ->where('id >', $sinceId)
                ->whereIn('status', ['waiting', 'in_progress', 'delay'])
                ->orderBy('id', 'ASC')
                ->findAll(20);

            foreach ($newRequests as &$r) {
                $r = $this->decorate($r);
            }
            unset($r);
        }

        $summary['new_requests'] = $newRequests;

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $summary,
        ]);
    }

    /**
     * GET /api/program-requests?status=...&search=...
     */
    public function index(): ResponseInterface
    {
        $status = trim((string) ($this->request->getGet('status') ?? 'active'));
        $search = trim((string) ($this->request->getGet('search') ?? ''));
        $limit  = max(1, min(2000, (int) ($this->request->getGet('limit') ?? 150)));

        $builder = $this->requests;

        if ($status === 'active') {
            $builder = $builder->whereIn('status', ['waiting', 'in_progress', 'delay']);
        } elseif ($status === 'not_completed') {
            $builder = $builder->whereIn('status', ['waiting', 'in_progress', 'delay', 'declined']);
        } elseif (in_array($status, ['waiting', 'in_progress', 'delay', 'declined', 'completed'], true)) {
            $builder = $builder->where('status', $status);
        }

        if ($search !== '') {
            $builder = $builder->groupStart()
                ->like('request_code', $search)
                ->orLike('queue_number', $search)
                ->orLike('reporter_name', $search)
                ->orLike('department', $search)
                ->orLike('program_name', $search)
                ->orLike('program_purpose', $search)
                ->orLike('detail', $search)
                ->orLike('it_notes', $search)
                ->groupEnd();
        }

        if ($status === 'all') {
            $builder = $builder->orderBy('id', 'DESC');
        } elseif (in_array($status, ['completed', 'declined'], true)) {
            $builder = $builder->orderBy('updated_at', 'DESC')->orderBy('id', 'DESC');
        } else {
            $builder = $builder
                ->orderBy("FIELD(status, 'waiting', 'in_progress', 'delay', 'declined', 'completed')", '', false)
                ->orderBy('id', 'ASC');
        }

        $items = $builder->findAll($limit);
        foreach ($items as &$item) {
            $item = $this->decorate($item);
        }
        unset($item);

        return $this->response->setJSON([
            'status' => 'ok',
            'count'  => count($items),
            'data'   => $items,
        ]);
    }

    /**
     * GET /api/program-requests/(:num)
     */
    public function show(int $id): ResponseInterface
    {
        $row = $this->requests->find($id);
        if (! $row) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Request program tidak ditemukan.',
            ]);
        }

        $row = $this->decorate($row);
        $row['logs'] = $this->logs
            ->where('request_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $row,
        ]);
    }

    /**
     * POST /api/program-requests/(:num)/status
     * Ubah status otomatis: waiting | in_progress | delay | declined
     */
    public function updateStatus(int $id): ResponseInterface
    {
        $row = $this->requests->find($id);
        if (! $row) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Request program tidak ditemukan.',
            ]);
        }

        if (($row['status'] ?? '') === 'completed') {
            return $this->lockedCompletedResponse();
        }

        $payload   = $this->getPayload();
        $newStatus = trim((string) ($payload['status'] ?? ''));

        $allowed = ['waiting', 'in_progress', 'delay', 'declined'];
        if (! in_array($newStatus, $allowed, true)) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'Status tidak valid. Pilih: waiting, in_progress, delay, atau declined.',
            ]);
        }

        $handledBy = trim((string) ($payload['handled_by'] ?? ($row['handled_by'] ?? '')));
        $notes     = array_key_exists('it_notes', $payload)
            ? trim((string) $payload['it_notes'])
            : ($row['it_notes'] ?? null);

        $now = date('Y-m-d H:i:s');
        $updateData = [
            'status'       => $newStatus,
            'it_notes'     => $notes !== '' ? $notes : null,
            'completed_at' => null,
        ];

        if ($newStatus === 'waiting') {
            $updateData['handled_by'] = $handledBy !== '' ? $handledBy : null;
        } else {
            $updateData['handled_by'] = $handledBy !== '' ? $handledBy : 'Tim IT Support';
            if ($newStatus === 'in_progress') {
                $updateData['started_at'] = $row['started_at'] ?: $now;
            }
        }

        $this->requests->update($id, $updateData);

        $labelMap   = ProgramRequestModel::STATUS_LABELS;
        $statusText = $labelMap[$newStatus] ?? $newStatus;
        $actor      = $updateData['handled_by'] ?: 'Tim IT Support';
        $logNote    = 'Status Request Program diubah menjadi ' . $statusText . '.';
        if ($notes !== null && $notes !== '') {
            $logNote .= ' Catatan: ' . $notes;
        }
        $this->logs->record($id, $newStatus, $actor, $logNote);

        $updated = $this->decorate($this->requests->find($id));
        $updated['logs'] = $this->logs
            ->where('request_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();

        return $this->response->setJSON([
            'status'  => 'ok',
            'message' => "Status Request Program diubah menjadi {$statusText}.",
            'data'    => $updated,
        ]);
    }

    /**
     * POST /api/program-requests/(:num)/complete
     * Tandai Request Program selesai (status OK) dan kunci permanen.
     */
    public function complete(int $id): ResponseInterface
    {
        $row = $this->requests->find($id);
        if (! $row) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Request program tidak ditemukan.',
            ]);
        }

        if (($row['status'] ?? '') === 'completed') {
            return $this->lockedCompletedResponse();
        }

        $payload   = $this->getPayload();
        $handledBy = trim((string) ($payload['handled_by'] ?? ($row['handled_by'] ?? 'Tim IT Support')));
        if ($handledBy === '') {
            $handledBy = 'Tim IT Support';
        }
        $notes = array_key_exists('it_notes', $payload)
            ? trim((string) $payload['it_notes'])
            : trim((string) ($row['it_notes'] ?? ''));

        $now = date('Y-m-d H:i:s');
        $this->requests->update($id, [
            'status'       => 'completed',
            'handled_by'   => $handledBy,
            'it_notes'     => $notes !== '' ? $notes : null,
            'started_at'   => $row['started_at'] ?: $now,
            'completed_at' => $now,
        ]);

        $logNote = 'Request Program ditandai selesai (OK) dan dikunci permanen.';
        if ($notes !== '') {
            $logNote .= ' Catatan: ' . $notes;
        }
        $this->logs->record($id, 'completed', $handledBy, $logNote);

        $updated = $this->decorate($this->requests->find($id));
        $updated['logs'] = $this->logs
            ->where('request_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();

        return $this->response->setJSON([
            'status'  => 'ok',
            'message' => 'Request Program berhasil ditandai selesai (OK) dan dikunci permanen.',
            'data'    => $updated,
        ]);
    }

    /**
     * DELETE /api/program-requests/(:num) atau POST /api/program-requests/(:num)/delete
     */
    public function delete(int $id): ResponseInterface
    {
        $row = $this->requests->find($id);
        if (! $row) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Request program tidak ditemukan.',
            ]);
        }

        if (($row['status'] ?? '') === 'completed') {
            return $this->lockedCompletedResponse();
        }

        $this->removeFile($row['flowchart_path'] ?? null);
        $this->requests->delete($id);

        return $this->response->setJSON([
            'status'     => 'ok',
            'message'    => sprintf('Request Program %s (%s) berhasil dihapus.', $row['queue_number'], $row['program_name']),
            'deleted_id' => $id,
        ]);
    }

    /**
     * GET /api/program-requests/export?format=xlsx|csv
     */
    public function export(): ResponseInterface
    {
        $status = trim((string) ($this->request->getGet('status') ?? 'all'));
        $format = strtolower(trim((string) ($this->request->getGet('format') ?? 'xlsx')));
        $builder = $this->requests;

        if (in_array($status, ['waiting', 'in_progress', 'delay', 'declined', 'completed'], true)) {
            $builder = $builder->where('status', $status);
        }

        $rows = $builder->orderBy('id', 'DESC')->findAll(2000);
        $statusMap = ProgramRequestModel::STATUS_LABELS;

        $columns = [
            ['label' => 'No', 'width' => 6, 'align' => 'center', 'type' => 'number'],
            ['label' => 'Kode Request', 'width' => 19, 'align' => 'center'],
            ['label' => 'No Antrian', 'width' => 12, 'align' => 'center'],
            ['label' => 'Tanggal', 'width' => 13, 'align' => 'center'],
            ['label' => 'Status', 'width' => 15, 'align' => 'center'],
            ['label' => 'Departement', 'width' => 20, 'align' => 'left'],
            ['label' => 'User', 'width' => 20, 'align' => 'left'],
            ['label' => 'Nama Program', 'width' => 28, 'align' => 'left'],
            ['label' => 'Tujuan Program', 'width' => 30, 'align' => 'left'],
            ['label' => 'Detail', 'width' => 40, 'align' => 'left'],
            ['label' => 'Lampiran Flowchart', 'width' => 24, 'align' => 'left'],
            ['label' => 'PIC IT', 'width' => 18, 'align' => 'left'],
            ['label' => 'Catatan IT', 'width' => 30, 'align' => 'left'],
            ['label' => 'Waktu Diajukan', 'width' => 21, 'align' => 'center'],
            ['label' => 'Waktu Mulai', 'width' => 21, 'align' => 'center'],
            ['label' => 'Waktu Selesai', 'width' => 21, 'align' => 'center'],
        ];

        $exportRows = [];
        foreach ($rows as $idx => $row) {
            $exportRows[] = [
                $idx + 1,
                (string) ($row['request_code'] ?? ''),
                (string) ($row['queue_number'] ?? ''),
                $this->formatDateId($row['queue_date'] ?? null),
                $statusMap[$row['status']] ?? (string) ($row['status'] ?? ''),
                (string) ($row['department'] ?? ''),
                (string) ($row['reporter_name'] ?? ''),
                (string) ($row['program_name'] ?? ''),
                (string) ($row['program_purpose'] ?? ''),
                (string) ($row['detail'] ?? ''),
                (string) ($row['flowchart_original_name'] ?? '-'),
                (string) ($row['handled_by'] ?? ''),
                (string) ($row['it_notes'] ?? ''),
                $this->formatDateTimeId($row['created_at'] ?? null),
                $this->formatDateTimeId($row['started_at'] ?? null),
                $this->formatDateTimeId($row['completed_at'] ?? null),
            ];
        }

        if ($format === 'csv') {
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, array_column($columns, 'label'), ';');
            foreach ($exportRows as $r) {
                fputcsv($stream, $r, ';');
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            fclose($stream);

            $filename = 'laporan-request-program-' . date('Ymd-His') . '.csv';
            return $this->response
                ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
                ->setBody($csv);
        }

        $writer = new SimpleXlsxWriter();
        $subtitle = sprintf('Diekspor pada: %s WIB  •  Total Data: %d request', date('d/m/Y H:i'), count($exportRows));
        $xlsxBinary = $writer->build(
            'Request Program',
            'LAPORAN REQUEST PEMBUATAN PROGRAM IT',
            $subtitle,
            $columns,
            $exportRows
        );

        $filename = 'laporan-request-program-' . date('Ymd-His') . '.xlsx';
        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($xlsxBinary))
            ->setBody($xlsxBinary);
    }

    private function decorate(array $row): array
    {
        $path = $row['flowchart_path'] ?? null;
        $row['flowchart_url'] = $path ? base_url(ltrim($path, '/')) : null;
        $ext = $path ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : '';
        $row['flowchart_is_image'] = in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp', 'svg'], true);
        return $row;
    }

    private function lockedCompletedResponse(): ResponseInterface
    {
        return $this->response->setStatusCode(403)->setJSON([
            'status'  => 'error',
            'message' => 'Request Program ini sudah selesai (status OK) dan terkunci permanen, tidak dapat diubah atau dihapus lagi.',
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

    private function removeFile(?string $path): void
    {
        if (! $path) {
            return;
        }
        $fullPath = FCPATH . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($path, '/\\'));
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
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
}
