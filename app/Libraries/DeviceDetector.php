<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Database;

/**
 * Deteksi identitas perangkat (Hostname, MAC Address, IP Address) langsung dari tabel
 * `server_suhu_db.windows_monitoring`:
 * 1. Deteksi langsung hostname PC (lokal / Reverse DNS) -> cocokkan ke `windows_monitoring`.
 * 2. Jika belum ketemu, deteksi MAC Address (via ARP table Windows LAN) -> cari di `windows_monitoring`.
 * 3. Jika belum ketemu, cari berdasarkan IP Address client di `windows_monitoring`.
 * 4. Format nama pembuat tiket otomatis: `username/hostname` dan departemen dari kolom `department`.
 */
class DeviceDetector
{
    public static function normalizeHostname(?string $hostname): string
    {
        $clean = trim((string) $hostname);
        if ($clean === '') {
            return '';
        }

        // Ambil nama host singkat tanpa domain suffix (mis. DESK70.corp.local -> DESK70)
        if (str_contains($clean, '.')) {
            $clean = explode('.', $clean)[0];
        }

        return strtoupper(trim($clean));
    }

    public static function normalizeMac(?string $mac): ?string
    {
        $clean = strtoupper(trim((string) $mac));
        if ($clean === '') {
            return null;
        }

        $hex = preg_replace('/[^0-9A-F]/', '', $clean) ?? '';
        if (strlen($hex) === 12) {
            return implode('-', str_split($hex, 2));
        }

        return str_replace(':', '-', $clean);
    }

    /**
     * Gabungkan nama user dengan hostname asli PC hasil deteksi server (`username/hostname`).
     * Mencegah user mengubah atau memalsukan bagian `/hostname` dari form website.
     */
    public static function attachHostnameToUser(string $reporterName, ?string $hostname): string
    {
        $cleanName = trim($reporterName);
        $normHost  = self::normalizeHostname($hostname);

        if ($normHost === '') {
            return mb_substr($cleanName, 0, 120);
        }

        if (str_contains($cleanName, '/')) {
            $cleanName = trim(explode('/', $cleanName)[0]);
        }

        if ($cleanName === '') {
            return mb_substr($normHost, 0, 120);
        }

        $suffix  = '/' . $normHost;
        $maxBase = max(1, 120 - mb_strlen($suffix));

        return mb_substr($cleanName, 0, $maxBase) . $suffix;
    }

    /**
     * Deteksi perangkat dari HTTP request saat ini.
     */
    public function detect(IncomingRequest $request): array
    {
        $rawIp = $this->extractClientIp($request);
        return $this->detectForIp($rawIp);
    }

    /**
     * Deteksi perangkat berdasarkan alamat IP tertentu langsung dari `windows_monitoring`.
     */
    public function detectForIp(string $rawIp): array
    {
        $serverHostname = self::normalizeHostname((string) gethostname());
        $serverLanIp    = $this->resolveServerLanIp();

        $isLoopback = in_array($rawIp, ['127.0.0.1', '::1', 'localhost', ''], true);
        $clientIp   = $isLoopback ? ($serverLanIp ?: '127.0.0.1') : $rawIp;
        $isLocalPc  = $isLoopback || ($serverLanIp !== '' && $clientIp === $serverLanIp);

        $directHostname   = null;
        $detectedMac      = null;
        $resolvedHostname = null;
        $matchedBy        = null;
        $detectionSource  = null;
        $monitoringRow    = null;

        // 1. Deteksi langsung hostname (lokal atau Reverse DNS LAN)
        if ($isLocalPc && $serverHostname !== '') {
            $directHostname   = $serverHostname;
            $resolvedHostname = $serverHostname;
        } elseif (filter_var($clientIp, FILTER_VALIDATE_IP)) {
            $rdns = @gethostbyaddr($clientIp);
            if (is_string($rdns) && $rdns !== '' && $rdns !== $clientIp) {
                $normRdns = self::normalizeHostname($rdns);
                if ($normRdns !== '' && $normRdns !== 'LOCALHOST') {
                    $directHostname   = $normRdns;
                    $resolvedHostname = $normRdns;
                }
            }
        }

        // 2. Deteksi MAC address via ARP table Windows (untuk client LAN)
        if (! $isLocalPc && filter_var($clientIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $detectedMac = $this->lookupMacFromArp($clientIp);
        }

        // 3. Lookup langsung ke `server_suhu_db.windows_monitoring`
        //    Prioritas: Hostname langsung -> MAC Address -> IP Address
        if ($resolvedHostname !== null) {
            $monitoringRow = $this->findMonitoringByHostname($resolvedHostname);
            if ($monitoringRow !== null) {
                $matchedBy       = 'hostname';
                $detectionSource = 'windows_monitoring_hostname';
            }
        }

        if ($monitoringRow === null && $detectedMac !== null) {
            $monitoringRow = $this->findMonitoringByMac($detectedMac);
            if ($monitoringRow !== null) {
                $matchedBy       = 'mac_address';
                $detectionSource = 'windows_monitoring_mac';
            }
        }

        if ($monitoringRow === null && filter_var($clientIp, FILTER_VALIDATE_IP)) {
            $monitoringRow = $this->findMonitoringByIp($clientIp);
            if ($monitoringRow !== null) {
                $matchedBy       = 'ip_address';
                $detectionSource = 'windows_monitoring_ip';
            }
        }

        $rawUsername   = null;
        $rawDepartment = null;

        if ($monitoringRow !== null) {
            if (! empty($monitoringRow['hostname'])) {
                $resolvedHostname = self::normalizeHostname((string) $monitoringRow['hostname']);
            }
            if ($detectedMac === null && ! empty($monitoringRow['mac_address'])) {
                $detectedMac = self::normalizeMac((string) $monitoringRow['mac_address']);
            }
            if (($clientIp === '' || $clientIp === '127.0.0.1') && ! empty($monitoringRow['ip'])) {
                $clientIp = trim((string) $monitoringRow['ip']);
            }

            $rawUsername   = $this->cleanField($monitoringRow['username'] ?? null);
            $rawDepartment = $this->cleanField($monitoringRow['department'] ?? null);
        }

        // Format nama pembuat tiket: `username/hostname`
        $formattedUserName = null;
        if ($rawUsername !== null && $resolvedHostname !== null && $resolvedHostname !== '') {
            $formattedUserName = $rawUsername . '/' . $resolvedHostname;
        } elseif ($rawUsername !== null) {
            $formattedUserName = $rawUsername;
        }

        $isDetected = $monitoringRow !== null && $formattedUserName !== null && $rawDepartment !== null;

        return [
            'detected'         => $isDetected,
            'hostname'         => $resolvedHostname,
            'direct_hostname'  => $directHostname,
            'ip_address'       => $clientIp ?: null,
            'mac_address'      => $detectedMac,
            'username'         => $rawUsername,
            'user_name'        => $formattedUserName,
            'department'       => $rawDepartment,
            'matched_by'       => $matchedBy,
            'detection_source' => $detectionSource,
            'monitoring_found' => $monitoringRow !== null,
        ];
    }

    public function findMonitoringByHostname(string $hostname): ?array
    {
        $norm = self::normalizeHostname($hostname);
        if ($norm === '') {
            return null;
        }

        $db = $this->getMonitoringDb();
        if (! $db) {
            return null;
        }

        try {
            $row = $db->table('windows_monitoring')
                ->select('id, ip, mac_address, hostname, username, department, system_model, os_name, updated_at')
                ->where('UPPER(hostname)', $norm)
                ->orderBy("(CASE WHEN username IS NOT NULL AND TRIM(username) != '' AND department IS NOT NULL AND TRIM(department) != '' THEN 0 ELSE 1 END)", 'ASC', false)
                ->orderBy('updated_at', 'DESC')
                ->get(1)
                ->getRowArray();

            return is_array($row) ? $row : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function findMonitoringByMac(string $mac): ?array
    {
        $norm = self::normalizeMac($mac);
        if (! $norm) {
            return null;
        }

        $db = $this->getMonitoringDb();
        if (! $db) {
            return null;
        }

        try {
            $row = $db->table('windows_monitoring')
                ->select('id, ip, mac_address, hostname, username, department, system_model, os_name, updated_at')
                ->where("UPPER(REPLACE(mac_address, ':', '-'))", $norm)
                ->orderBy("(CASE WHEN username IS NOT NULL AND TRIM(username) != '' AND department IS NOT NULL AND TRIM(department) != '' THEN 0 ELSE 1 END)", 'ASC', false)
                ->orderBy('updated_at', 'DESC')
                ->get(1)
                ->getRowArray();

            return is_array($row) ? $row : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function findMonitoringByIp(string $ip): ?array
    {
        $clean = trim($ip);
        if ($clean === '') {
            return null;
        }

        $db = $this->getMonitoringDb();
        if (! $db) {
            return null;
        }

        try {
            $row = $db->table('windows_monitoring')
                ->select('id, ip, mac_address, hostname, username, department, system_model, os_name, updated_at')
                ->where('ip', $clean)
                ->orderBy("(CASE WHEN username IS NOT NULL AND TRIM(username) != '' AND department IS NOT NULL AND TRIM(department) != '' THEN 0 ELSE 1 END)", 'ASC', false)
                ->orderBy('updated_at', 'DESC')
                ->get(1)
                ->getRowArray();

            return is_array($row) ? $row : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function cleanField(?string $value): ?string
    {
        $v = trim((string) $value);
        if ($v === '' || $v === '-' || strtolower($v) === 'null') {
            return null;
        }

        return $v;
    }

    private function getMonitoringDb(): ?BaseConnection
    {
        try {
            $db = Database::connect('monitoring', false);
            $db->initialize();
            return $db;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function extractClientIp(IncomingRequest $request): string
    {
        $forwarded = trim((string) $request->getHeaderLine('X-Forwarded-For'));
        if ($forwarded !== '') {
            $parts = explode(',', $forwarded);
            $first = trim($parts[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }

        $realIp = trim((string) $request->getHeaderLine('X-Real-IP'));
        if ($realIp !== '' && filter_var($realIp, FILTER_VALIDATE_IP)) {
            return $realIp;
        }

        return trim((string) $request->getIPAddress());
    }

    private function resolveServerLanIp(): string
    {
        $host = gethostname();
        if (is_string($host) && $host !== '') {
            $ip = @gethostbyname($host);
            if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $ip !== '127.0.0.1') {
                return $ip;
            }
        }

        $serverAddr = (string) ($_SERVER['SERVER_ADDR'] ?? '');
        if (filter_var($serverAddr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $serverAddr !== '127.0.0.1') {
            return $serverAddr;
        }

        return '';
    }

    /**
     * Ambil MAC address client di subnet LAN yang sama dari Windows ARP cache (`arp -a <ip>`).
     */
    private function lookupMacFromArp(string $ip): ?string
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return null;
        }
        if (! function_exists('exec')) {
            return null;
        }

        $output = [];
        $code   = 0;
        @exec('arp -a ' . escapeshellarg($ip), $output, $code);
        if ($code !== 0 || $output === []) {
            return null;
        }

        $quotedIp = preg_quote($ip, '/');
        foreach ($output as $line) {
            if (preg_match('/\b' . $quotedIp . '\s+([0-9a-f]{2}(?:-[0-9a-f]{2}){5})\b/i', $line, $m)) {
                return self::normalizeMac($m[1]);
            }
        }

        return null;
    }
}
