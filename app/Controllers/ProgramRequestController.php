<?php

namespace App\Controllers;

use App\Libraries\DeviceDetector;
use App\Models\ProgramRequestLogModel;
use App\Models\ProgramRequestModel;
use App\Models\TicketModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class ProgramRequestController extends BaseController
{
    protected ProgramRequestModel $requests;
    protected ProgramRequestLogModel $logs;
    protected DeviceDetector $deviceDetector;

    private const MAX_FLOWCHART_BYTES = 26214400; // 25 MB

    private const ALLOWED_EXTENSIONS = [
        'pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp', 'svg',
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'vsd', 'vsdx', 'drawio', 'zip', 'rar',
    ];

    public function __construct()
    {
        $this->requests       = new ProgramRequestModel();
        $this->logs           = new ProgramRequestLogModel();
        $this->deviceDetector = new DeviceDetector();
    }

    /**
     * GET /request-program
     * Halaman Form App Request & Papan Status Antrian Request Program.
     */
    public function index(): string
    {
        $summary    = $this->requests->getSummary();
        $deviceInfo = $this->deviceDetector->detect($this->request);

        return view('portal/program_request', [
            'title'          => 'Request Program — Ticketting',
            'activeNav'      => 'program_request',
            'departments'    => TicketModel::DEPARTMENTS,
            'summary'        => $summary,
            'deviceInfo'     => $deviceInfo,
            'createdRequest' => session()->getFlashdata('created_program_request'),
        ]);
    }

    /**
     * GET /request-program/list
     * Halaman daftar tabel seluruh Request Program dengan filter pada header tabel.
     */
    public function list(): string
    {
        $initialStatus = trim((string) ($this->request->getGet('status') ?? ''));
        $allowedStatuses = ['waiting', 'in_progress', 'delay', 'declined', 'completed'];
        if (! in_array($initialStatus, $allowedStatuses, true)) {
            $initialStatus = '';
        }

        $items = $this->requests
            ->orderBy('id', 'DESC')
            ->findAll(1000);

        $departments = [];
        foreach ($items as &$item) {
            $path = $item['flowchart_path'] ?? null;
            $item['flowchart_url'] = $path ? base_url(ltrim($path, '/')) : null;
            $dept = trim((string) ($item['department'] ?? ''));
            if ($dept !== '' && ! in_array($dept, $departments, true)) {
                $departments[] = $dept;
            }
        }
        unset($item);
        sort($departments);

        $summary = $this->requests->getSummary();

        return view('portal/program_request_list', [
            'title'         => 'Daftar Request Program — Ticketting',
            'activeNav'     => 'program_request',
            'items'         => $items,
            'departments'   => $departments,
            'summary'       => $summary,
            'initialStatus' => $initialStatus,
        ]);
    }

    /**
     * POST /request-program/submit
     * Simpan pengajuan permintaan pembuatan program beserta lampiran flowchart (maks. 25MB).
     */
    public function submit(): RedirectResponse
    {
        $deviceInfo = $this->deviceDetector->detect($this->request);

        $department = trim((string) $this->request->getPost('department'));
        $userName   = trim((string) $this->request->getPost('reporter_name'));
        if ($department === '' && ! empty($deviceInfo['department'])) {
            $department = (string) $deviceInfo['department'];
        }
        if ($userName === '' && ! empty($deviceInfo['username'])) {
            $userName = (string) $deviceInfo['username'];
        }

        $programName    = trim((string) $this->request->getPost('program_name'));
        $programPurpose = trim((string) $this->request->getPost('program_purpose'));
        $detail         = trim((string) $this->request->getPost('detail'));

        $errors = [];
        if ($department === '' || mb_strlen($department) > 100) {
            $errors['department'] = 'Departement wajib diisi.';
        }
        if (mb_strlen($userName) < 2 || mb_strlen($userName) > 120) {
            $errors['reporter_name'] = 'User wajib diisi (minimal 2 karakter).';
        }
        if (mb_strlen($programName) < 2 || mb_strlen($programName) > 200) {
            $errors['program_name'] = 'Nama Program wajib diisi (minimal 2 karakter).';
        }
        if (mb_strlen($programPurpose) < 3 || mb_strlen($programPurpose) > 255) {
            $errors['program_purpose'] = 'Tujuan Program wajib diisi (minimal 3 karakter).';
        }
        if (mb_strlen($detail) < 5) {
            $errors['detail'] = 'Detail aplikasi wajib diisi (minimal 5 karakter).';
        }

        // Validasi & simpan Lampiran Flowchart (opsional, maks 25MB)
        $flowchartPath         = null;
        $flowchartOriginalName = null;
        $file                  = $this->request->getFile('flowchart');

        if ($file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            if (! $file->isValid()) {
                $errors['flowchart'] = 'Upload lampiran flowchart gagal: ' . $file->getErrorString();
            } else {
                $size = $file->getSize();
                if ($size > self::MAX_FLOWCHART_BYTES) {
                    $errors['flowchart'] = 'Ukuran file Lampiran Flowchart melebihi batas maksimal 25MB.';
                }

                $ext = strtolower((string) $file->getClientExtension());
                if ($ext === '' || ! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                    $errors['flowchart'] = 'Format file tidak didukung. Gunakan PDF, gambar (PNG/JPG/WEBP), Office (DOCX/XLSX/PPTX), VSDX, DRAWIO, atau ZIP.';
                }
            }
        }

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        if ($file !== null && $file->isValid() && ! $file->hasMoved()) {
            $uploadDir = FCPATH . 'uploads' . DIRECTORY_SEPARATOR . 'flowcharts';
            if (! is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }
            $newFileName = $file->getRandomName();
            $file->move($uploadDir, $newFileName);
            $flowchartPath         = 'uploads/flowcharts/' . $newFileName;
            $flowchartOriginalName = $file->getClientName();
        }

        // Tempelkan hostname asli PC secara otomatis di server (user tidak dapat memalsukan hostname)
        $finalUserName = DeviceDetector::attachHostnameToUser($userName, $deviceInfo['hostname'] ?? null);

        $ids = $this->requests->generateQueueIdentifiers();

        $location = '-';
        if (! empty($deviceInfo['hostname']) && ! empty($deviceInfo['ip_address'])) {
            $location = $deviceInfo['hostname'] . ' (' . $deviceInfo['ip_address'] . ')';
        } elseif (! empty($deviceInfo['hostname'])) {
            $location = (string) $deviceInfo['hostname'];
        } elseif (! empty($deviceInfo['ip_address'])) {
            $location = (string) $deviceInfo['ip_address'];
        }

        $newId = (int) $this->requests->insert([
            'request_code'            => $ids['request_code'],
            'queue_number'            => $ids['queue_number'],
            'queue_date'              => $ids['queue_date'],
            'queue_seq'               => $ids['queue_seq'],
            'reporter_name'           => $finalUserName,
            'department'              => $department,
            'location'                => $location,
            'program_name'            => $programName,
            'program_purpose'         => $programPurpose,
            'detail'                  => $detail,
            'flowchart_path'          => $flowchartPath,
            'flowchart_original_name' => $flowchartOriginalName,
            'status'                  => 'waiting',
        ], true);

        $note = ! empty($deviceInfo['hostname'])
            ? sprintf('User mengajukan Request Program "%s" melalui website (PC: %s, IP: %s).', $programName, $deviceInfo['hostname'], $deviceInfo['ip_address'] ?? '-')
            : sprintf('User mengajukan Request Program "%s" melalui website.', $programName);
        $this->logs->record($newId, 'created', $finalUserName, $note);

        $position = $this->requests->getQueuePosition($newId);

        return redirect()
            ->to(site_url('request-program'))
            ->with('created_program_request', [
                'queue_number'    => $ids['queue_number'],
                'request_code'    => $ids['request_code'],
                'reporter_name'   => $finalUserName,
                'department'      => $department,
                'program_name'    => $programName,
                'program_purpose' => $programPurpose,
                'flowchart_name'  => $flowchartOriginalName,
                'position'        => $position,
                'created_at'      => date('H:i'),
            ]);
    }

    /**
     * GET /api/program-requests/live
     * Endpoint JSON publik untuk auto-refresh papan Request Program di website.
     */
    public function liveQueue(): ResponseInterface
    {
        $summary = $this->requests->getSummary();

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $summary,
        ]);
    }
}
