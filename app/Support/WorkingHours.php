<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Perhitungan waktu dalam JAM KERJA.
 *
 * Dipakai untuk SLA resmi (konfirmasi laporan < 30 menit) dan untuk menghitung
 * umur tiket. Semua perhitungan mengabaikan waktu di luar jam kerja:
 *   - hanya hari kerja (default Senin-Jumat),
 *   - di dalam rentang jam kerja (default 09:00-17:00),
 *   - hari libur nasional di config('ams.holidays') dikecualikan.
 *
 * Contoh: laporan masuk 07:30 -> hitungan mulai 09:00 hari yang sama.
 */
class WorkingHours
{
    /** @return array<int, int> */
    public static function workDays(): array
    {
        return array_map('intval', (array) config('ams.work_days', [1, 2, 3, 4, 5]));
    }

    /** @return array<int, string> */
    public static function holidays(): array
    {
        return (array) config('ams.holidays', []);
    }

    public static function isWorkDay(CarbonInterface $date): bool
    {
        if (!in_array((int) $date->dayOfWeekIso, self::workDays(), true)) {
            return false;
        }

        return !in_array($date->toDateString(), self::holidays(), true);
    }

    /** Awal jam kerja pada hari itu; null bila bukan hari kerja. */
    public static function dayStart(CarbonInterface $date): ?Carbon
    {
        if (!self::isWorkDay($date)) {
            return null;
        }

        return Carbon::parse($date->toDateString())->setTime(...self::timeParts((string) config('ams.work_start', '09:00')));
    }

    /** Akhir jam kerja pada hari itu; null bila bukan hari kerja. */
    public static function dayEnd(CarbonInterface $date): ?Carbon
    {
        if (!self::isWorkDay($date)) {
            return null;
        }

        return Carbon::parse($date->toDateString())->setTime(...self::timeParts((string) config('ams.work_end', '17:00')));
    }

    /**
     * Titik kerja pertama pada atau setelah waktu tertentu.
     * Di luar jam kerja / hari libur -> jam kerja berikutnya.
     */
    public static function startPoint(CarbonInterface $moment): Carbon
    {
        $cursor = Carbon::parse($moment->toDateTimeString());

        for ($guard = 0; $guard < 400; $guard++) {
            $start = self::dayStart($cursor);
            $end = self::dayEnd($cursor);

            if ($start && $end) {
                if ($cursor->lessThan($start)) {
                    return $start;
                }
                if ($cursor->lessThan($end)) {
                    return $cursor;
                }
            }

            $cursor = $cursor->copy()->addDay()->startOfDay();
        }

        return Carbon::parse($moment->toDateTimeString());
    }

    /** Tambah N menit JAM KERJA. */
    public static function addMinutes(CarbonInterface $from, int $minutes): Carbon
    {
        $cursor = self::startPoint($from);
        $remaining = max(0, $minutes);

        for ($guard = 0; $guard < 400 && $remaining > 0; $guard++) {
            $end = self::dayEnd($cursor);

            if (!$end) {
                $cursor = self::startPoint($cursor->copy()->addDay()->startOfDay());
                continue;
            }

            $available = (int) $cursor->diffInMinutes($end);

            if ($remaining <= $available) {
                return $cursor->copy()->addMinutes($remaining);
            }

            $remaining -= $available;
            $cursor = self::startPoint($end->copy()->addMinute());
        }

        return $cursor;
    }

    /** Jumlah menit JAM KERJA antara dua waktu. */
    public static function minutesBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        if ($to->lessThanOrEqualTo($from)) {
            return 0;
        }

        $total = 0;
        $cursor = self::startPoint($from);

        for ($guard = 0; $guard < 400 && $cursor->lessThan($to); $guard++) {
            $end = self::dayEnd($cursor);

            if (!$end) {
                $cursor = self::startPoint($cursor->copy()->addDay()->startOfDay());
                continue;
            }

            $segmentEnd = $end->lessThan($to) ? $end->copy() : $to->copy();

            if ($segmentEnd->greaterThan($cursor)) {
                $total += (int) $cursor->diffInMinutes($segmentEnd);
            }

            $cursor = self::startPoint($end->copy()->addMinute());
        }

        return $total;
    }

    /** @return array{0: int, 1: int} */
    private static function timeParts(string $time): array
    {
        $parts = explode(':', $time);

        return [(int) ($parts[0] ?? 9), (int) ($parts[1] ?? 0)];
    }
}
