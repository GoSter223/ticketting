<?php

namespace App\Libraries;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Kalkulator Downtime Otomatis berdasarkan Jam Kerja & Jam Istirahat (WIB / Asia/Jakarta):
 *
 * - Senin s/d Kamis:
 *   Jam kerja     : 07:00 - 16:10
 *   Jam istirahat : 09:30 - 09:40, 12:00 - 12:50, 14:30 - 14:40
 *   (Total jam kerja efektif = 480 menit / 8 jam)
 *
 * - Jumat:
 *   Jam kerja     : 07:00 - 16:40
 *   Jam istirahat : 09:30 - 09:40, 11:40 - 13:00, 14:30 - 14:40
 *   (Total jam kerja efektif = 480 menit / 8 jam)
 *
 * - Sabtu & Minggu: Libur (tidak dihitung)
 * - Hari libur tambahan (opsional, format YYYY-MM-DD): tidak dihitung
 */
class DowntimeCalculator
{
    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * Segmen jam kerja efektif per hari (dalam detik sejak 00:00:00).
     *
     * Senin - Kamis:
     *   07:00-09:30, 09:40-12:00, 12:50-14:30, 14:40-16:10
     */
    private const MON_THU_SEGMENTS = [
        [7 * 3600, 9 * 3600 + 30 * 60],           // 07:00 - 09:30
        [9 * 3600 + 40 * 60, 12 * 3600],          // 09:40 - 12:00
        [12 * 3600 + 50 * 60, 14 * 3600 + 30 * 60], // 12:50 - 14:30
        [14 * 3600 + 40 * 60, 16 * 3600 + 10 * 60], // 14:40 - 16:10
    ];

    /**
     * Jumat:
     *   07:00-09:30, 09:40-11:40, 13:00-14:30, 14:40-16:40
     */
    private const FRI_SEGMENTS = [
        [7 * 3600, 9 * 3600 + 30 * 60],           // 07:00 - 09:30
        [9 * 3600 + 40 * 60, 11 * 3600 + 40 * 60], // 09:40 - 11:40
        [13 * 3600, 14 * 3600 + 30 * 60],         // 13:00 - 14:30
        [14 * 3600 + 40 * 60, 16 * 3600 + 40 * 60], // 14:40 - 16:40
    ];

    /**
     * Daftar tanggal hari libur nasional tambahan (YYYY-MM-DD), bisa diisi via .env
     * `app.holidays = '2026-08-17,2026-12-25'` jika diperlukan.
     *
     * @return array<string, true>
     */
    public static function getHolidays(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $cached = [];
        $raw = $_ENV['app.holidays'] ?? $_SERVER['app.holidays'] ?? '';
        if (is_string($raw) && trim($raw) !== '') {
            foreach (explode(',', $raw) as $d) {
                $d = trim($d);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1) {
                    $cached[$d] = true;
                }
            }
        }

        return $cached;
    }

    /**
     * Ambil segmen jam kerja efektif untuk tanggal tertentu.
     *
     * @return list<array{0:int,1:int}>
     */
    public static function getSegmentsForDate(DateTimeImmutable $date, ?array $holidays = null): array
    {
        $dow = (int) $date->format('N'); // 1 = Senin ... 7 = Minggu
        if ($dow >= 6) {
            return [];
        }

        $holidayMap = $holidays ?? self::getHolidays();
        if (isset($holidayMap[$date->format('Y-m-d')])) {
            return [];
        }

        return $dow === 5 ? self::FRI_SEGMENTS : self::MON_THU_SEGMENTS;
    }

    /**
     * Cek apakah suatu waktu berada di dalam jam kerja efektif (bukan istirahat / luar jam kerja / libur).
     */
    public static function isWorkingTime(?string $dateTimeStr = null, ?array $holidays = null): bool
    {
        $tz = new DateTimeZone(self::TIMEZONE);
        $dt = self::parseDateTime($dateTimeStr, $tz) ?? new DateTimeImmutable('now', $tz);

        $segments = self::getSegmentsForDate($dt, $holidays);
        if ($segments === []) {
            return false;
        }

        $secOfDay = ((int) $dt->format('H')) * 3600
            + ((int) $dt->format('i')) * 60
            + (int) $dt->format('s');

        foreach ($segments as [$segStart, $segEnd]) {
            if ($secOfDay >= $segStart && $secOfDay < $segEnd) {
                return true;
            }
        }

        return false;
    }

    /**
     * Hitung total detik jam kerja efektif antara $startStr dan $endStr.
     * Tidak menghitung jam istirahat, di luar jam kerja, Sabtu/Minggu, dan hari libur.
     */
    public static function workingSecondsBetween(?string $startStr, ?string $endStr, ?array $holidays = null): int
    {
        if (! $startStr || ! $endStr) {
            return 0;
        }

        $tz    = new DateTimeZone(self::TIMEZONE);
        $start = self::parseDateTime($startStr, $tz);
        $end   = self::parseDateTime($endStr, $tz);

        if (! $start || ! $end || $end <= $start) {
            return 0;
        }

        $holidayMap = $holidays ?? self::getHolidays();
        $startTs    = $start->getTimestamp();
        $endTs      = $end->getTimestamp();

        $cursor = $start->setTime(0, 0, 0);
        $endDay = $end->setTime(0, 0, 0);
        $oneDay = new DateInterval('P1D');
        $total  = 0;

        while ($cursor <= $endDay) {
            $segments = self::getSegmentsForDate($cursor, $holidayMap);
            if ($segments !== []) {
                $dayMidnightTs = $cursor->getTimestamp();
                foreach ($segments as [$segStartSec, $segEndSec]) {
                    $segStartTs = $dayMidnightTs + $segStartSec;
                    $segEndTs   = $dayMidnightTs + $segEndSec;

                    $overlapStart = max($startTs, $segStartTs);
                    $overlapEnd   = min($endTs, $segEndTs);

                    if ($overlapEnd > $overlapStart) {
                        $total += ($overlapEnd - $overlapStart);
                    }
                }
            }
            $cursor = $cursor->add($oneDay);
        }

        return $total;
    }

    /**
     * Hitung akumulasi terbaru (banked + segmen berjalan) untuk sebuah tiket pada waktu $nowStr.
     *
     * @return array{repair_seconds:int, sparepart_seconds:int, total_seconds:int}
     */
    public static function calculateAccumulated(array $ticket, ?string $nowStr = null): array
    {
        $now = $nowStr ?: date('Y-m-d H:i:s');

        $repairSec    = max(0, (int) ($ticket['downtime_repair_seconds'] ?? 0));
        $sparepartSec = max(0, (int) ($ticket['downtime_sparepart_seconds'] ?? 0));
        $status       = (string) ($ticket['status'] ?? 'pending');

        $since = $ticket['status_changed_at']
            ?? $ticket['started_at']
            ?? $ticket['updated_at']
            ?? $ticket['created_at']
            ?? null;

        if ($status === 'in_progress' && $since) {
            $repairSec += self::workingSecondsBetween((string) $since, $now);
        } elseif ($status === 'waiting_sparepart' && $since) {
            $sparepartSec += self::workingSecondsBetween((string) $since, $now);
        }

        return [
            'repair_seconds'    => $repairSec,
            'sparepart_seconds' => $sparepartSec,
            'total_seconds'     => $repairSec + $sparepartSec,
        ];
    }

    /**
     * Format durasi detik ke teks ringkas bahasa Indonesia (mis. "2 jam 15 mnt", "45 mnt", "30 dtk", "0 mnt").
     */
    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        if ($seconds === 0) {
            return '0 mnt';
        }
        if ($seconds < 60) {
            return $seconds . ' dtk';
        }

        $totalMinutes = intdiv($seconds, 60);
        $hours        = intdiv($totalMinutes, 60);
        $minutes      = $totalMinutes % 60;

        if ($hours > 0) {
            return $minutes > 0
                ? sprintf('%d jam %d mnt', $hours, $minutes)
                : sprintf('%d jam', $hours);
        }

        return sprintf('%d mnt', $minutes);
    }

    /**
     * Buat ringkasan teks gabungan untuk kolom `downtime` agar tetap informatif.
     */
    public static function formatSummary(int $repairSeconds, int $sparepartSeconds): string
    {
        $parts = [];
        if ($repairSeconds > 0) {
            $parts[] = 'Repair: ' . self::formatDuration($repairSeconds);
        }
        if ($sparepartSeconds > 0) {
            $parts[] = 'Sparepart: ' . self::formatDuration($sparepartSeconds);
        }

        if ($parts === []) {
            return '0 mnt';
        }

        return implode(' | ', $parts);
    }

    /**
     * Tambahkan field downtime otomatis real-time pada payload tiket API.
     */
    public static function enrichTicket(array $ticket, ?string $nowStr = null): array
    {
        $now  = $nowStr ?: date('Y-m-d H:i:s');
        $calc = self::calculateAccumulated($ticket, $now);

        $ticket['downtime_repair_banked_seconds']    = max(0, (int) ($ticket['downtime_repair_seconds'] ?? 0));
        $ticket['downtime_sparepart_banked_seconds'] = max(0, (int) ($ticket['downtime_sparepart_seconds'] ?? 0));
        $ticket['downtime_repair_seconds']           = $calc['repair_seconds'];
        $ticket['downtime_sparepart_seconds']        = $calc['sparepart_seconds'];
        $ticket['downtime_total_seconds']            = $calc['total_seconds'];
        $ticket['downtime_repair_label']             = self::formatDuration($calc['repair_seconds']);
        $ticket['downtime_sparepart_label']          = self::formatDuration($calc['sparepart_seconds']);
        $ticket['downtime_total_label']              = self::formatDuration($calc['total_seconds']);
        $ticket['downtime']                          = self::formatSummary($calc['repair_seconds'], $calc['sparepart_seconds']);
        $ticket['is_within_working_hours']           = self::isWorkingTime($now);

        return $ticket;
    }

    private static function parseDateTime(?string $str, DateTimeZone $tz): ?DateTimeImmutable
    {
        if (! $str) {
            return null;
        }

        try {
            return new DateTimeImmutable(trim($str), $tz);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
