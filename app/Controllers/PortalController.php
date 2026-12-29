<?php

namespace App\Controllers;

use App\Libraries\DeviceDetector;
use App\Models\TicketLogModel;
use App\Models\TicketModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class PortalController extends BaseController
{
    protected TicketModel $tickets;
    protected TicketLogModel $logs;
    protected DeviceDetector $deviceDetector;

    public function __construct()
    {
        $this->tickets        = new TicketModel();
        $this->logs           = new TicketLogModel();
        $this->deviceDetector = new DeviceDetector();
    }

    /**
     * Halaman tunggal portal karyawan: ambil nomor antrian & laporkan permasalahan IT.
     */
    public function index(): string
    {
        $summary    = $this->tickets->getSummary();
        $deviceInfo = $this->deviceDetector->detect($this->request);

        return view('portal/index', [
            'title'         => 'Ticketting',
            'activeNav'     => 'it_problem',
            'departments'   => TicketModel::DEPARTMENTS,
            'summary'       => $summary,
            'deviceInfo'    => $deviceInfo,
            'createdTicket' => session()->getFlashdata('created_ticket'),
        ]);
    }

    /**
     * Simpan pengajuan tiket antrian dari karyawan lalu kembali ke halaman yang sama
     * sambil menampilkan kartu nomor antrian yang baru diterbitkan.
     */
    public function submit(): RedirectResponse
    {
        $deviceInfo = $this->deviceDetector->detect($this->request);

        $reporterName = trim((string) $this->request->getPost('reporter_name'));
        $department   = trim((string) $this->request->getPost('department'));
        if ($reporterName === '' && ! empty($deviceInfo['username'])) {
            $reporterName = (string) $deviceInfo['username'];
        }
        if ($department === '' && ! empty($deviceInfo['department'])) {
            $department = (string) $deviceInfo['department'];
        }

        $description = trim((string) $this->request->getPost('description'));
        $priority    = (string) ($this->request->getPost('priority') ?: 'normal');
        if (! in_array($priority, ['normal', 'critical'], true)) {
            $priority = 'normal';
        }

        $errors = [];
        if (mb_strlen($reporterName) < 2 || mb_strlen($reporterName) > 120) {
            $errors['reporter_name'] = 'Nama wajib diisi (minimal 2 karakter).';
        }
        if ($department === '' || mb_strlen($department) > 100) {
            $errors['department'] = 'Departemen wajib diisi.';
        }
        if (mb_strlen($description) < 4) {
            $errors['description'] = 'Permasalahan wajib diisi (minimal 4 karakter).';
        }

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        // Tempelkan hostname asli PC secara otomatis di server (user tidak dapat memalsukan hostname)
        $finalReporterName = DeviceDetector::attachHostnameToUser($reporterName, $deviceInfo['hostname'] ?? null);

        $ids      = $this->tickets->generateQueueIdentifiers();
        $subject  = self::makeSubjectFromDescription($description);
        $category = self::detectCategory($description);

        $location = '-';
        if (! empty($deviceInfo['hostname']) && ! empty($deviceInfo['ip_address'])) {
            $location = $deviceInfo['hostname'] . ' (' . $deviceInfo['ip_address'] . ')';
        } elseif (! empty($deviceInfo['hostname'])) {
            $location = (string) $deviceInfo['hostname'];
        } elseif (! empty($deviceInfo['ip_address'])) {
            $location = (string) $deviceInfo['ip_address'];
        }

        $ticketId = (int) $this->tickets->insert([
            'ticket_code'     => $ids['ticket_code'],
            'queue_number'    => $ids['queue_number'],
            'queue_date'      => $ids['queue_date'],
            'queue_seq'       => $ids['queue_seq'],
            'reporter_name'   => $finalReporterName,
            'employee_id'     => null,
            'department'      => $department,
            'location'        => $location,
            'contact_ext'     => null,
            'category'        => $category,
            'priority'        => $priority,
            'subject'         => $subject,
            'description'     => $description,
            'attachment_path' => null,
            'status'          => 'pending',
        ], true);

        $detectNote = ! empty($deviceInfo['hostname'])
            ? sprintf('User mengajukan tiket antrian melalui website (PC: %s, IP: %s).', $deviceInfo['hostname'], $deviceInfo['ip_address'] ?? '-')
            : 'User mengajukan tiket antrian melalui website.';
        $this->logs->record($ticketId, 'created', $finalReporterName, $detectNote);

        $position = $this->tickets->getQueuePosition($ticketId);

        return redirect()
            ->to(site_url('/'))
            ->with('created_ticket', [
                'queue_number'  => $ids['queue_number'],
                'ticket_code'   => $ids['ticket_code'],
                'reporter_name' => $finalReporterName,
                'department'    => $department,
                'description'   => $description,
                'priority'      => $priority,
                'position'      => $position,
                'created_at'    => date('H:i'),
            ]);
    }

    /**
     * GET /api/queue/live
     * Endpoint JSON publik untuk auto-refresh papan antrian pada halaman utama.
     */
    public function liveQueue(): ResponseInterface
    {
        $summary = $this->tickets->getSummary();

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $summary,
        ]);
    }

    /**
     * GET /api/device/detect
     * Endpoint JSON publik untuk memeriksa hasil deteksi PC dari `server_suhu_db.windows_monitoring`.
     */
    public function detectDevice(): ResponseInterface
    {
        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $this->deviceDetector->detect($this->request),
        ]);
    }

    public static function makeSubjectFromDescription(string $description): string
    {
        $firstLine = trim(preg_split('/\r\n|\r|\n/', $description)[0] ?? $description);
        $firstLine = preg_replace('/\s+/', ' ', $firstLine) ?? $firstLine;
        if (mb_strlen($firstLine) > 100) {
            return mb_substr($firstLine, 0, 97) . '...';
        }
        return $firstLine !== '' ? $firstLine : 'Keluhan IT Support';
    }

    public static function detectCategory(string $text): string
    {
        $lower = mb_strtolower($text);
        if (preg_match('/sinyal|lag|lambat|lemot|wifi|wi-fi|jaringan|lan|internet|koneksi|putus|ping/u', $lower)) {
            return 'Jaringan / Sinyal Lag';
        }
        if (preg_match('/program|aplikasi|software|app|erp|sistem|tidak berjalan|tidak bisa dibuka|crash|error|force close/u', $lower)) {
            return 'Program / Aplikasi Tidak Berjalan';
        }
        if (preg_match('/printer|print|cetak|scanner|scan|barcode|label|zebra/u', $lower)) {
            return 'Printer / Barcode Scanner';
        }
        if (preg_match('/email|akun|login|password|sandi|user/u', $lower)) {
            return 'Email / Akun / Login';
        }
        if (preg_match('/server|database|db|sql/u', $lower)) {
            return 'Server / ERP / Database';
        }
        if (preg_match('/pc|komputer|laptop|monitor|keyboard|mouse|hang|mati|nyala|cpu|harddisk|ssd/u', $lower)) {
            return 'Hardware / PC / Laptop';
        }
        if (preg_match('/cctv|absen|fingerprint|mesin/u', $lower)) {
            return 'CCTV / Absensi / Perangkat Pabrik';
        }
        return 'Lainnya';
    }
}
