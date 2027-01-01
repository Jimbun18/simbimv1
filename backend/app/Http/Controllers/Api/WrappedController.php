<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyActivity;
use App\Models\LearningProgress;
use App\Models\Setting;
use App\Models\StudentAttendance;
use App\Models\StudentObservation;
use App\Models\TeacherAttendance;
use App\Models\TeacherDailyJournal;
use App\Models\TeacherDailyJournalStudent;
use App\Services\TeacherAttendanceService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WrappedController extends Controller
{
    private const MOTIVATION_QUOTES = [
        'Setiap ilmu yang diajarkan sepanjang bulan ini adalah amal jariyah yang tak pernah terputus. Terima kasih sudah hadir sepenuh hati untuk anak-anak SDI Bina Insan Mandiri.',
        'Guru yang ikhlas tidak hanya mengajar di papan tulis, tetapi juga menanamkan adab dan keteladanan di hati murid-muridnya. Terima kasih atas dedikasi bulan ini!',
        'Bulan yang penuh ikhtiar adalah bulan yang penuh keberkahan. Semoga setiap lelahmu bulan ini Allah catat sebagai kebaikan berlipat ganda.',
        'Langkah kecil setiap hari membentuk generasi besar di masa depan. Bangga menjadi bagian dari keluarga besar SDI Bina Insan Mandiri!',
        'Konsistensi dan ketulusan adalah kunci keberhasilan mendidik. Terus menginspirasi dengan senyum dan kesabaran di bulan berikutnya.',
    ];

    private function canAccessWrapped($user): bool
    {
        if (!$user || !$user->role) {
            return false;
        }
        return in_array($user->role->nama, ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'], true);
    }

    private function normalizeMonth(?string $raw): string
    {
        $raw = trim((string) $raw);
        if (preg_match('/^(\d{4}-\d{2})/', $raw, $m)) {
            return $m[1];
        }
        return Carbon::today()->format('Y-m');
    }

    private function getConfig(): array
    {
        $enabled = (string) Setting::get('wrapped.enabled', '0') === '1';
        $month = $this->normalizeMonth((string) Setting::get('wrapped.date', ''));
        $title = trim((string) Setting::get('wrapped.title', ''));
        if ($title === '') {
            $title = 'SIM-BIM Wrapped';
        }

        return [
            'enabled' => $enabled,
            'date' => $month,
            'month' => $month,
            'title' => $title,
        ];
    }

    /**
     * Cek cepat status aktif Wrapped untuk banner/popup otomatis di frontend.
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $cfg = $this->getConfig();
        $allowed = $this->canAccessWrapped($user);

        return response()->json([
            'success' => true,
            'data' => [
                'enabled' => $allowed && $cfg['enabled'],
                'raw_enabled' => $cfg['enabled'],
                'date' => $cfg['month'],
                'month' => $cfg['month'],
                'title' => $cfg['title'],
                'allowed' => $allowed,
            ],
        ]);
    }

    /**
     * Susun data slide SIM-BIM Wrapped untuk rangkuman 1 bulan (YYYY-MM).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$this->canAccessWrapped($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Fitur SIM-BIM Wrapped hanya tersedia untuk Guru, Tendik, Kepala Sekolah, Admin, dan Pengawas.',
            ], 403);
        }

        $cfg = $this->getConfig();
        $isPreview = $request->boolean('preview') && $user->isAdmin();

        if (!$cfg['enabled'] && !$isPreview) {
            return response()->json([
                'success' => false,
                'message' => 'SIM-BIM Wrapped sedang dinonaktifkan oleh Admin.',
            ], 403);
        }

        $overrideDate = $request->query('date') ?? $request->query('month');
        $targetMonth = ($isPreview && is_string($overrideDate) && trim($overrideDate) !== '')
            ? $this->normalizeMonth($overrideDate)
            : $cfg['month'];

        $monthStart = Carbon::createFromFormat('Y-m', $targetMonth)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $startDate = $monthStart->toDateString();
        $endDate = $monthEnd->toDateString();
        $todayStr = Carbon::today()->toDateString();
        $syncEndDate = $endDate < $todayStr ? $endDate : $todayStr;

        $monthLabel = $monthStart->locale('id')->translatedFormat('F Y');

        // Sinkronisasi auto-checkout pukul 15:00 untuk rentang bulan terpilih
        if ($startDate <= $syncEndDate) {
            TeacherAttendanceService::syncAutoCheckout($startDate, $syncEndDate);
        }

        // 1. Data Personal Presensi & Jam Kerja (1 Bulan)
        $teacher = $user->teacher;
        $staff = $user->staff;
        $myAtts = collect();
        if ($teacher) {
            $myAtts = TeacherAttendance::where('teacher_id', $teacher->id)
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->get();
        } elseif ($staff) {
            $myAtts = TeacherAttendance::where('staff_id', $staff->id)
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->get();
        }

        $hadirTepatWaktu = $myAtts->where('status', 'hadir')->where('is_terlambat', false)->count();
        $terlambatCount = $myAtts->filter(fn ($r) => $r->status === 'terlambat' || $r->is_terlambat)->count();
        $dinasCount = $myAtts->where('status', 'dinas')->count();
        $izinCount = $myAtts->where('status', 'izin')->count();
        $sakitCount = $myAtts->where('status', 'sakit')->count();
        $totalHadir = $hadirTepatWaktu + $terlambatCount + $dinasCount;

        $totalRegularMinutes = 0;
        $totalOvertimeMinutes = 0;
        $autoCheckoutCount = 0;
        foreach ($myAtts as $att) {
            $totalRegularMinutes += TeacherAttendanceService::computeRegularWorkMinutes($att->jam_masuk, $att->jam_keluar, $att->status);
            if ($att->lembur_status === 'approved') {
                $totalOvertimeMinutes += (int) $att->lembur_durasi_menit;
            }
            if ($att->auto_checkout) {
                $autoCheckoutCount++;
            }
        }

        $jamMasukSeconds = $myAtts
            ->pluck('jam_masuk')
            ->filter(fn ($j) => is_string($j) && preg_match('/^\d{1,2}:\d{2}/', trim($j)))
            ->map(fn ($j) => TeacherAttendanceService::timeToSeconds($j));
        $avgJamMasuk = $jamMasukSeconds->count() > 0
            ? gmdate('H:i', (int) round($jamMasukSeconds->avg()))
            : null;

        $personalAttendance = [
            'has_profile' => (bool) ($teacher || $staff),
            'total_hadir' => $totalHadir,
            'hadir_tepat_waktu' => $hadirTepatWaktu,
            'terlambat' => $terlambatCount,
            'izin' => $izinCount,
            'sakit' => $sakitCount,
            'dinas' => $dinasCount,
            'auto_checkout_count' => $autoCheckoutCount,
            'avg_jam_masuk' => $avgJamMasuk,
            'jam_kerja_label' => TeacherAttendanceService::formatMinutes($totalRegularMinutes),
            'lembur_label' => TeacherAttendanceService::formatMinutes($totalOvertimeMinutes),
            'total_jam_label' => TeacherAttendanceService::formatMinutes($totalRegularMinutes + $totalOvertimeMinutes),
            'has_overtime' => $totalOvertimeMinutes > 0,
        ];

        // 2. Data Personal Jurnal Harian & Capaian Siswa (1 Bulan)
        $journalsSubmitted = 0;
        $myEntriesCount = 0;
        $myStudentRowsCount = 0;
        $myObservationsCount = 0;

        if ($teacher) {
            $myJournals = TeacherDailyJournal::withCount('entries')
                ->where('teacher_id', $teacher->id)
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->get();

            $journalsSubmitted = $myJournals->whereIn('status', ['submitted', 'reviewed'])->count();
            $myEntriesCount = (int) $myJournals->sum('entries_count');
            $journalIds = $myJournals->pluck('id')->all();

            if (!empty($journalIds)) {
                $myStudentRowsCount = TeacherDailyJournalStudent::whereHas('entry', function ($q) use ($journalIds) {
                    $q->whereIn('journal_id', $journalIds);
                })->count();
            }

            $myObservationsCount = StudentObservation::where('teacher_id', $teacher->id)
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->count();
        }

        $personalJournal = [
            'has_profile' => (bool) $teacher,
            'journals_submitted' => $journalsSubmitted,
            'entries_count' => $myEntriesCount,
            'student_rows_count' => $myStudentRowsCount,
            'observations_count' => $myObservationsCount,
        ];

        // 3. Sorotan Sekolah (1 Bulan)
        $schoolAttRecs = TeacherAttendance::with(['teacher:id,nama_lengkap', 'staff:id,nama_lengkap'])
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->whereIn('status', ['hadir', 'terlambat', 'dinas'])
            ->get();

        // Hitung rata-rata jam masuk paling pagi (minimal 3 hari hadir jika ada)
        $groupedByPerson = $schoolAttRecs
            ->filter(fn ($r) => !empty($r->jam_masuk))
            ->groupBy(fn ($r) => $r->teacher_id ? "t-{$r->teacher_id}" : "s-{$r->staff_id}");

        $earliestPerson = $groupedByPerson
            ->map(function ($recs) {
                $first = $recs->first();
                $avgSec = (int) round($recs->map(fn ($r) => TeacherAttendanceService::timeToSeconds($r->jam_masuk))->avg());
                return [
                    'name' => $first->teacher?->nama_lengkap ?? $first->staff?->nama_lengkap ?? null,
                    'avg_sec' => $avgSec,
                    'avg_time' => gmdate('H:i', $avgSec),
                    'days' => $recs->count(),
                ];
            })
            ->filter(fn ($p) => !empty($p['name']))
            ->sortBy('avg_sec')
            ->first();

        // Guru dengan jurnal terkirim terbanyak bulan ini
        $topJournalRow = TeacherDailyJournal::with('teacher:id,nama_lengkap')
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->whereIn('status', ['submitted', 'reviewed'])
            ->get()
            ->groupBy('teacher_id')
            ->map(fn ($recs) => [
                'name' => $recs->first()->teacher?->nama_lengkap,
                'count' => $recs->count(),
            ])
            ->filter(fn ($r) => !empty($r['name']))
            ->sortByDesc('count')
            ->first();

        $totalJournalsSubmitted = TeacherDailyJournal::whereBetween('tanggal', [$startDate, $endDate])
            ->whereIn('status', ['submitted', 'reviewed'])
            ->count();

        $totalActivities = DailyActivity::whereBetween('tanggal', [$startDate, $endDate])->count();
        $totalProgress = LearningProgress::whereBetween('tanggal', [$startDate, $endDate])->count();
        $totalObservationsSchool = StudentObservation::whereBetween('tanggal', [$startDate, $endDate])->count();

        $studentAttQuery = StudentAttendance::whereBetween('tanggal', [$startDate, $endDate]);
        $totalStudentAtt = (clone $studentAttQuery)->count();
        $presentStudentAtt = (clone $studentAttQuery)->where('status', 'hadir')->count();
        $studentAttPct = $totalStudentAtt > 0
            ? round(($presentStudentAtt / $totalStudentAtt) * 100, 1)
            : 0.0;

        $quoteIndex = abs(crc32($user->id . '-' . $targetMonth)) % count(self::MOTIVATION_QUOTES);
        $motivationQuote = self::MOTIVATION_QUOTES[$quoteIndex];

        return response()->json([
            'success' => true,
            'data' => [
                'title' => $cfg['title'],
                'date' => $targetMonth,
                'month' => $targetMonth,
                'date_label' => $monthLabel,
                'is_preview' => $isPreview,
                'user' => [
                    'name' => $teacher?->nama_lengkap ?? $staff?->nama_lengkap ?? $user->nama,
                    'role_label' => $user->role?->label ?? ucfirst(str_replace('_', ' ', $user->role?->nama ?? 'Pengguna')),
                ],
                'personal_attendance' => $personalAttendance,
                'personal_journal' => $personalJournal,
                'school_highlights' => [
                    'total_ptk_checkins' => $schoolAttRecs->count(),
                    'journals_submitted' => $totalJournalsSubmitted,
                    'activities_count' => $totalActivities,
                    'progress_count' => $totalProgress,
                    'observations_count' => $totalObservationsSchool,
                    'student_attendance_pct' => $studentAttPct,
                    'earliest_ptk_name' => $earliestPerson['name'] ?? null,
                    'earliest_ptk_time' => $earliestPerson['avg_time'] ?? null,
                    'top_journal_name' => $topJournalRow['name'] ?? null,
                    'top_journal_count' => $topJournalRow['count'] ?? 0,
                ],
                'motivation_quote' => $motivationQuote,
            ],
        ]);
    }
}
