<?php

namespace App\Services;

use App\Models\SchoolCalendar;
use App\Models\Setting;
use App\Models\Staff;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use Carbon\Carbon;

class TeacherAttendanceService
{
    /**
     * Sinkronisasi otomatis status Alpa bagi guru & tendik aktif yang tidak absen dan tidak mengajukan izin.
     * Mengikuti kalender akademik: jika hari libur (Minggu atau terdaftar di kalender sebagai libur), otomatis diabaikan.
     */
    public static function syncAutoAlpha(string|\DateTimeInterface|null $date = null): int
    {
        $targetDate = $date ? Carbon::parse($date)->toDateString() : now()->toDateString();
        $isToday = $targetDate === now()->toDateString();

        // 1. Cek kalender akademik: hari libur tidak pernah di-alpa-kan
        $holiday = SchoolCalendar::checkHoliday($targetDate);
        if ($holiday['is_holiday']) {
            return 0;
        }

        // 2. Jika hari ini, periksa apakah sudah melewati batas akhir jam kerja/sekolah (cutoff sore)
        // Guru yang datang terlambat TETAP DIANGGAP HADIR (terlambat), BUKAN alpa.
        // Alpa HANYA untuk PTK yang sama sekali tidak absen hingga jam kerja sekolah berakhir.
        if ($isToday) {
            $cutoff = Setting::get('auto_alpha_cutoff_time', '16:00');
            $currentTime = now()->format('H:i');
            if ($currentTime < $cutoff) {
                // Selama jam sekolah masih aktif hari ini, jangan tandai alpa otomatis
                return 0;
            }
        }

        // 3. Ambil seluruh PTK aktif (staf yang sudah terdaftar sebagai guru tidak diduplikasi)
        $activeTeachers = Teacher::where('status', 'aktif')->get();
        $teacherUserIds = $activeTeachers->pluck('user_id')->filter()->unique();
        $teacherNiks = $activeTeachers->pluck('nik')->filter()->unique();
        $activeStaffs = Staff::where('status', 'aktif')
            ->whereNotIn('user_id', $teacherUserIds)
            ->whereNotIn('nik', $teacherNiks)
            ->get();

        // 4. Ambil ID yang sudah tercatat hadir/izin/sakit/alpa pada tanggal ini
        $existing = TeacherAttendance::whereDate('tanggal', $targetDate)->get();
        $existingTeacherIds = $existing->whereNotNull('teacher_id')->pluck('teacher_id')->toArray();
        $existingStaffIds = $existing->whereNotNull('staff_id')->pluck('staff_id')->toArray();

        $createdCount = 0;

        foreach ($activeTeachers as $teacher) {
            if (!in_array($teacher->id, $existingTeacherIds, true)) {
                TeacherAttendance::create([
                    'teacher_id' => $teacher->id,
                    'staff_id' => null,
                    'tanggal' => $targetDate,
                    'jam_masuk' => null,
                    'jam_keluar' => null,
                    'status' => 'alpa',
                    'status_persetujuan' => 'disetujui',
                    'keterangan' => 'Alpa (Otomatis Kalender Akademik)',
                    'is_terlambat' => false,
                    'menit_keterlambatan' => 0,
                    'created_by' => 1,
                ]);
                $createdCount++;
            }
        }

        foreach ($activeStaffs as $staff) {
            if (!in_array($staff->id, $existingStaffIds, true)) {
                TeacherAttendance::create([
                    'teacher_id' => null,
                    'staff_id' => $staff->id,
                    'tanggal' => $targetDate,
                    'jam_masuk' => null,
                    'jam_keluar' => null,
                    'status' => 'alpa',
                    'status_persetujuan' => 'disetujui',
                    'keterangan' => 'Alpa (Otomatis Kalender Akademik)',
                    'is_terlambat' => false,
                    'menit_keterlambatan' => 0,
                    'created_by' => 1,
                ]);
                $createdCount++;
            }
        }

        return $createdCount;
    }

    /**
     * Sinkronisasi otomatis status Alpa dalam rentang tanggal tertentu (untuk rekapitulasi).
     */
    public static function syncAutoAlphaRange(string $startDate, string $endDate): int
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        $today = now()->toDateString();

        $totalCreated = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if ($d->toDateString() > $today) {
                break;
            }
            $totalCreated += self::syncAutoAlpha($d->toDateString());
        }

        return $totalCreated;
    }

    /**
     * Auto-tutup absen pulang di jam 15:00:00 bagi guru/tendik yang sudah presensi masuk
     * namun tidak melakukan presensi pulang pada hari lalu atau hari ini setelah jam 15:00.
     */
    public static function syncAutoCheckout(string $startDate, string $endDate): int
    {
        $now = now();
        $today = $now->toDateString();
        $isPastThreePm = $now->format('H:i:s') >= '15:00:00';

        $cutoffDate = $isPastThreePm ? $today : $now->copy()->subDay()->toDateString();
        $effectiveEnd = $endDate < $cutoffDate ? $endDate : $cutoffDate;

        if ($startDate > $effectiveEnd) {
            return 0;
        }

        $records = TeacherAttendance::whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $effectiveEnd)
            ->whereIn('status', ['hadir', 'terlambat', 'dinas'])
            ->whereNotNull('jam_masuk')
            ->whereNull('jam_keluar')
            ->get();

        $updated = 0;
        foreach ($records as $rec) {
            $ket = trim((string) ($rec->keterangan ?? ''));
            $note = str_contains($ket, 'Auto Checkout')
                ? $ket
                : trim(($ket ? "{$ket} | " : '') . 'Auto Checkout 15:00');
            $rec->update([
                'jam_keluar' => '15:00:00',
                'auto_checkout' => true,
                'keterangan' => $note,
            ]);
            $updated++;
        }

        return $updated;
    }

    /**
     * Hitung menit kerja reguler (jam_masuk -> min(jam_keluar, 15:00:00)).
     */
    public static function computeRegularWorkMinutes(?string $jamMasuk, ?string $jamKeluar, string $status): int
    {
        if (!in_array($status, ['hadir', 'terlambat', 'dinas'], true) || empty($jamMasuk)) {
            return 0;
        }
        $start = self::timeToSeconds($jamMasuk);
        $capEnd = 15 * 3600; // 15:00:00
        $end = !empty($jamKeluar) ? min(self::timeToSeconds($jamKeluar), $capEnd) : $capEnd;

        if ($end <= $start) {
            return 0;
        }

        return (int) floor(($end - $start) / 60);
    }

    public static function formatMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0j 0m';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return "{$h}j {$m}m";
    }

    public static function timeToSeconds(string $time): int
    {
        $parts = explode(':', trim($time));
        return ((int) ($parts[0] ?? 0) * 3600)
            + ((int) ($parts[1] ?? 0) * 60)
            + ((int) ($parts[2] ?? 0));
    }
}
