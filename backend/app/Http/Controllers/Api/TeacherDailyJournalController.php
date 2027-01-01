<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\DailyActivity;
use App\Models\LearningProgress;
use App\Models\InAppNotification;
use App\Models\Schedule;
use App\Models\SchoolCalendar;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\TahfidzGroup;
use App\Models\Teacher;
use App\Models\TeacherDailyJournal;
use App\Models\TeacherDailyJournalEntry;
use App\Models\TeacherDailyJournalStudent;
use App\Models\TeachingEvidence;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TeacherDailyJournalController extends Controller
{
    private const DAY_MAP = [
        0 => 'minggu',
        1 => 'senin',
        2 => 'selasa',
        3 => 'rabu',
        4 => 'kamis',
        5 => 'jumat',
        6 => 'sabtu',
    ];

    // Prefill fokus & indikator harian Matrikulasi/Akselerasi dari Sheet2 jadwal Semester 2
    private const MORNING_PROGRAM_GUIDES = [
        'senin' => [
            'matrikulasi' => 'Latihan membaca',
            'akselerasi' => 'Membaca kritis',
            'indikator' => 'Kelancaran membaca atau kemampuan menganalisis bacaan',
        ],
        'selasa' => [
            'matrikulasi' => 'Latihan menulis',
            'akselerasi' => 'Menulis kreatif',
            'indikator' => 'Ketepatan menulis atau kreativitas menyampaikan gagasan',
        ],
        'rabu' => [
            'matrikulasi' => 'Berhitung dasar',
            'akselerasi' => 'Tantangan numerasi',
            'indikator' => 'Ketepatan berhitung atau strategi menyelesaikan masalah',
        ],
        'kamis' => [
            'matrikulasi' => 'Membaca pemahaman',
            'akselerasi' => 'Analisis informasi',
            'indikator' => 'Kemampuan memahami atau menganalisis informasi',
        ],
        'jumat' => [
            'matrikulasi' => 'Permainan calistung',
            'akselerasi' => 'Kuis dan proyek mini',
            'indikator' => 'Partisipasi, ketuntasan tantangan, dan hasil karya',
        ],
    ];

    private function resolveTargetTeacher(Request $request): ?Teacher
    {
        $user = $request->user();
        if ($request->filled('teacher_id') && ($user->isAdmin() || $user->isPengawas())) {
            return Teacher::find($request->query('teacher_id'));
        }
        return $user->teacher;
    }

    private function resolveSemesterForDate(string $tanggal, ?AcademicYear $year): ?Semester
    {
        if (!$year) {
            return null;
        }

        $date = Carbon::parse($tanggal)->toDateString();

        $byRange = Semester::where('academic_year_id', $year->id)
            ->whereDate('tgl_mulai', '<=', $date)
            ->whereDate('tgl_selesai', '>=', $date)
            ->first();

        if ($byRange) {
            return $byRange;
        }

        return Semester::where('academic_year_id', $year->id)->where('status', 'aktif')->first()
            ?? Semester::where('academic_year_id', $year->id)->where('semester', 'genap')->first()
            ?? Semester::where('academic_year_id', $year->id)->first();
    }

    private function classifySchedule(Schedule $s): string
    {
        $judulLower = strtolower($s->judul_kegiatan ?? '');
        $subjectKode = strtoupper($s->subject?->kode ?? '');

        if ($subjectKode === 'TAHFIDZ' || str_contains($judulLower, 'tahfidz') || str_contains($judulLower, 'iqro')) {
            return 'tahfidz';
        }
        if (
            str_contains($judulLower, 'calistung') ||
            str_contains($judulLower, 'matrikulasi') ||
            str_contains($judulLower, 'akselerasi') ||
            str_contains($judulLower, 'remedial')
        ) {
            return 'program_pagi';
        }
        if (str_contains($judulLower, 'madin')) {
            return 'madin';
        }
        if (str_contains($judulLower, 'kokurikuler')) {
            return 'kokurikuler';
        }
        if (in_array($s->tipe_kegiatan, ['pembiasaan', 'istirahat'], true)) {
            return 'pembiasaan';
        }
        return 'kbm';
    }

    private function buildCardsForTeacher(Teacher $teacher, AcademicYear $year, ?Semester $semester, string $hari, string $tanggal): array
    {
        if ($hari === 'minggu') {
            return [];
        }

        $homeroomClassIds = SchoolClass::where('wali_kelas_id', $teacher->id)->pluck('id')->toArray();
        $hasTahfidzGroup = TahfidzGroup::where('status', 'aktif')
            ->where(function ($q) use ($teacher) {
                $q->where('teacher_id', $teacher->id)
                    ->orWhereHas('teachers', fn ($qt) => $qt->where('teachers.id', $teacher->id));
            })
            ->exists();

        $query = Schedule::with([
            'schoolClass:id,nama,tingkat',
            'subject:id,kode,nama,is_tematik,muatan_pelajaran',
            'timeSlot:id,nama,jam_mulai,jam_selesai,urutan',
        ])
            ->where('academic_year_id', $year->id)
            ->where('hari', $hari)
            ->where('status', 'aktif');

        if ($semester) {
            $query->where('semester_id', $semester->id);
        }

        $query->where(function ($q) use ($teacher, $homeroomClassIds) {
            $q->where('teacher_id', $teacher->id);
            if (!empty($homeroomClassIds)) {
                $q->orWhere(function ($q2) use ($homeroomClassIds) {
                    $q2->whereNull('teacher_id')
                        ->whereIn('class_id', $homeroomClassIds)
                        ->whereIn('tipe_kegiatan', ['pembiasaan', 'istirahat']);
                });
            }
        });

        $schedules = $query->get()->sortBy(fn ($s) => $s->timeSlot?->jam_mulai ?? '99:99')->values();

        // Auto-merge JP berurutan dengan kelas, jenis, dan judul dasar yang sama
        $merged = [];
        foreach ($schedules as $s) {
            $jenis = $this->classifySchedule($s);
            $jamMulai = substr($s->timeSlot?->jam_mulai ?? '00:00:00', 0, 5);
            $jamSelesai = substr($s->timeSlot?->jam_selesai ?? '00:00:00', 0, 5);
            $judul = $s->judul_kegiatan ?: ($s->subject?->nama ?? ($s->timeSlot?->nama ?? 'Kegiatan'));
            $isHomeroomAuto = is_null($s->teacher_id);

            $canMerge = false;
            if (!empty($merged)) {
                $lastIdx = count($merged) - 1;
                $last = &$merged[$lastIdx];
                if (
                    $last['class_id'] === $s->class_id &&
                    $last['subject_id'] === $s->subject_id &&
                    $last['jenis_entri'] === $jenis &&
                    $last['base_title'] === $judul &&
                    $last['jam_selesai'] === $jamMulai &&
                    in_array($jenis, ['kbm', 'madin', 'kokurikuler', 'tahfidz'], true)
                ) {
                    $last['schedule_ids'][] = $s->id;
                    $last['jam_selesai'] = $jamSelesai;
                    $last['jp_count']++;
                    $last['label_sesi'] = "{$last['base_title']} • {$last['jp_count']} JP";
                    $canMerge = true;
                }
                unset($last);
            }

            if (!$canMerge) {
                $merged[] = [
                    'entry_key' => "sched-{$s->id}",
                    'schedule_ids' => [$s->id],
                    'jam_mulai' => $jamMulai,
                    'jam_selesai' => $jamSelesai,
                    'base_title' => $judul,
                    'label_sesi' => $judul,
                    'jp_count' => 1,
                    'class_id' => $s->class_id,
                    'class_name' => $s->schoolClass?->nama,
                    'subject_id' => $s->subject_id,
                    'subject_kode' => $s->subject?->kode,
                    'muatan_pelajaran' => ($s->subject?->is_tematik && is_array($s->subject?->muatan_pelajaran))
                        ? $s->subject->muatan_pelajaran
                        : [],
                    'jenis_entri' => $jenis,
                    'is_scheduled' => true,
                    'is_homeroom_auto' => $isHomeroomAuto,
                    'requires_photo' => in_array($jenis, ['kbm', 'madin', 'kokurikuler'], true),
                    'morning_guide' => $jenis === 'program_pagi' ? (self::MORNING_PROGRAM_GUIDES[$hari] ?? null) : null,
                ];
            }
        }

        // Untuk tendik/guru yang TIDAK terjadwal di blok waktu tertentu, tetap tampilkan slot penuh harian
        // dengan opsi melaksanakan tugas lain: Piket, Tugas Pokok Fungsi, Tugas Tambahan/Kedinasan.
        $baseBlocks = [
            ['06:30', '07:00', 'Program Pagi', 'program_pagi'],
            ['07:00', '07:45', 'Program Lentera / Tahfidz & Iqro', 'tahfidz'],
            ['07:45', '08:10', 'Program Sholat Dhuha & Dzikir', 'pembiasaan'],
            ['08:10', '08:30', 'Program 5R', 'pembiasaan'],
            ['08:30', '09:05', 'Jam Pelajaran 1 (KBM)', 'kbm'],
            ['09:05', '09:40', 'Jam Pelajaran 2 (KBM)', 'kbm'],
            ['09:40', '10:00', 'Istirahat / Snack Time', 'pembiasaan'],
            ['10:00', '10:35', 'Jam Pelajaran 3 (KBM)', 'kbm'],
            ['10:35', '11:10', 'Jam Pelajaran 4 (KBM)', 'kbm'],
            ['11:10', '11:45', 'Jam Pelajaran 5 (KBM)', 'kbm'],
            ['11:45', '12:15', 'ISHOMA', 'pembiasaan'],
            ['12:15', '12:50', 'Student Diary / Kokurikuler', 'pembiasaan'],
            ['12:50', '13:25', 'Jam Pelajaran 6 / Student Diary', 'kbm'],
            ['13:25', '13:30', 'Persiapan Pulang', 'pembiasaan'],
            ['13:30', '14:00', 'Persiapan Madrasah Diniyah', 'pembiasaan'],
            ['14:00', '15:30', 'Program Madrasah Diniyah', 'madin'],
        ];

        $isCovered = function (string $bStart, string $bEnd) use ($merged): bool {
            foreach ($merged as $m) {
                // Overlap check: block overlaps any scheduled card
                if ($m['jam_mulai'] < $bEnd && $m['jam_selesai'] > $bStart) {
                    return true;
                }
            }
            return false;
        };

        foreach ($baseBlocks as [$bStart, $bEnd, $bLabel, $bJenis]) {
            if ($isCovered($bStart, $bEnd)) {
                continue;
            }
            $isAutoTahfidz = ($bJenis === 'tahfidz' && $hasTahfidzGroup);
            $merged[] = [
                'entry_key' => 'slot-' . str_replace(':', '', $bStart) . '-' . str_replace(':', '', $bEnd),
                'schedule_ids' => [],
                'jam_mulai' => $bStart,
                'jam_selesai' => $bEnd,
                'base_title' => $bLabel,
                'label_sesi' => $bLabel,
                'jp_count' => 1,
                'class_id' => null,
                'class_name' => null,
                'subject_id' => null,
                'subject_kode' => null,
                'jenis_entri' => $isAutoTahfidz ? 'tahfidz' : 'tugas_lain',
                'default_jenis' => $bJenis,
                'is_scheduled' => $isAutoTahfidz,
                'is_homeroom_auto' => false,
                'is_tahfidz_auto' => $isAutoTahfidz,
                'requires_photo' => false,
                'morning_guide' => $bJenis === 'program_pagi' ? (self::MORNING_PROGRAM_GUIDES[$hari] ?? null) : null,
            ];
        }

        usort($merged, fn ($a, $b) => strcmp($a['jam_mulai'], $b['jam_mulai']));

        return $merged;
    }

    public function today(Request $request): JsonResponse
    {
        $tanggal = Carbon::parse($request->query('tanggal', now()->toDateString()))->toDateString();
        $hari = self::DAY_MAP[Carbon::parse($tanggal)->dayOfWeek] ?? 'senin';

        $teacher = $this->resolveTargetTeacher($request);
        if (!$teacher) {
            return response()->json([
                'success' => false,
                'message' => 'Akun ini belum terhubung dengan data guru.',
                'data' => null,
            ], 422);
        }

        $activeYear = AcademicYear::getActive();
        if (!$activeYear) {
            return response()->json([
                'success' => false,
                'message' => 'Tahun ajaran aktif tidak ditemukan.',
                'data' => null,
            ], 422);
        }

        $semester = $this->resolveSemesterForDate($tanggal, $activeYear);

        $holidayInfo = SchoolCalendar::checkHoliday($tanggal);
        $calendarEvents = SchoolCalendar::where('is_libur', false)
            ->whereDate('tanggal_mulai', '<=', $tanggal)
            ->whereDate('tanggal_selesai', '>=', $tanggal)
            ->orderBy('id')
            ->get(['id', 'judul', 'deskripsi', 'tipe', 'mode_jurnal', 'jam_mulai_khusus', 'jam_selesai_khusus', 'warna']);

        $journal = TeacherDailyJournal::with([
            'entries.students.student:id,nama_lengkap,nis',
            'entries.schoolClass:id,nama',
            'entries.subject:id,kode,nama',
            'entries.observations:id,journal_entry_id,student_id,perilaku_diamati',
        ])
            ->where('teacher_id', $teacher->id)
            ->whereDate('tanggal', $tanggal)
            ->first();

        $entriesByKey = $journal
            ? $journal->entries->keyBy('entry_key')
            : collect();

        $overrideEvent = $calendarEvents->firstWhere('mode_jurnal', 'ganti_semua');

        if ($holidayInfo['is_holiday']) {
            // Hari libur (Minggu / Libur Nasional / Libur Semester): tidak perlu mengisi jurnal
            $cards = [];
        } elseif ($overrideEvent) {
            // Mode ganti_semua (mis. PSTS/PSAS, Pramuka Siaga): tampilkan 1 kartu kegiatan seharian
            $jamMulai = $overrideEvent->jam_mulai_khusus ? substr($overrideEvent->jam_mulai_khusus, 0, 5) : '07:00';
            $jamSelesai = $overrideEvent->jam_selesai_khusus ? substr($overrideEvent->jam_selesai_khusus, 0, 5) : '13:30';
            $cards = [[
                'entry_key' => "event-{$overrideEvent->id}",
                'schedule_ids' => [],
                'jam_mulai' => $jamMulai,
                'jam_selesai' => $jamSelesai,
                'base_title' => $overrideEvent->judul,
                'label_sesi' => $overrideEvent->judul,
                'jp_count' => 1,
                'class_id' => null,
                'class_name' => null,
                'subject_id' => null,
                'subject_kode' => null,
                'muatan_pelajaran' => [],
                'jenis_entri' => 'pembiasaan',
                'is_scheduled' => true,
                'is_special_event' => true,
                'event_tipe' => $overrideEvent->tipe,
                'event_deskripsi' => $overrideEvent->deskripsi,
                'is_homeroom_auto' => false,
                'requires_photo' => false,
                'morning_guide' => null,
            ]];
        } else {
            $cards = $this->buildCardsForTeacher($teacher, $activeYear, $semester, $hari, $tanggal);

            // Tambahkan kartu kegiatan khusus untuk event dengan mode_jurnal = sebagian
            foreach ($calendarEvents->where('mode_jurnal', 'sebagian') as $ev) {
                $jamMulai = $ev->jam_mulai_khusus ? substr($ev->jam_mulai_khusus, 0, 5) : '08:00';
                $jamSelesai = $ev->jam_selesai_khusus ? substr($ev->jam_selesai_khusus, 0, 5) : '11:30';
                $cards[] = [
                    'entry_key' => "event-{$ev->id}",
                    'schedule_ids' => [],
                    'jam_mulai' => $jamMulai,
                    'jam_selesai' => $jamSelesai,
                    'base_title' => $ev->judul,
                    'label_sesi' => $ev->judul,
                    'jp_count' => 1,
                    'class_id' => null,
                    'class_name' => null,
                    'subject_id' => null,
                    'subject_kode' => null,
                    'muatan_pelajaran' => [],
                    'jenis_entri' => 'pembiasaan',
                    'is_scheduled' => true,
                    'is_special_event' => true,
                    'event_tipe' => $ev->tipe,
                    'event_deskripsi' => $ev->deskripsi,
                    'is_homeroom_auto' => false,
                    'requires_photo' => false,
                    'morning_guide' => null,
                ];
            }
            usort($cards, fn ($a, $b) => strcmp($a['jam_mulai'], $b['jam_mulai']));
        }

        // Gabungkan kartu dari jadwal + entry tersimpan (termasuk prefill teaching_evidence lama jika ada)
        $timeline = [];
        $filledCount = 0;

        foreach ($cards as $card) {
            $entry = $entriesByKey->get($card['entry_key']);
            $existingEvidence = null;
            if (!$entry && !empty($card['schedule_ids'])) {
                $existingEvidence = TeachingEvidence::whereIn('schedule_id', $card['schedule_ids'])
                    ->whereDate('tanggal', $tanggal)
                    ->first();
            }

            $isFilled = (bool) $entry || (bool) $existingEvidence;
            if ($isFilled) {
                $filledCount++;
            }

            $timeline[] = array_merge($card, [
                'source' => 'schedule',
                'is_filled' => $isFilled,
                'entry' => $entry ? $this->formatEntry($entry) : ($existingEvidence ? [
                    'id' => null,
                    'status' => 'selesai',
                    'sub_tipe_tugas' => null,
                    'judul_atau_materi' => $existingEvidence->materi_ajar,
                    'catatan' => $existingEvidence->catatan,
                    'photo_path' => $existingEvidence->photo_path,
                    'publish_to_activities' => false,
                    'teaching_evidence_id' => $existingEvidence->id,
                    'daily_activity_id' => null,
                    'students' => [],
                    'observations_count' => 0,
                ] : null),
            ]);
        }

        // Tambahkan entri Tugas Lain di luar jadwal
        if ($journal) {
            foreach ($journal->entries as $entry) {
                if ($entry->entry_key && str_starts_with($entry->entry_key, 'extra-')) {
                    $filledCount++;
                    $timeline[] = [
                        'entry_key' => $entry->entry_key,
                        'schedule_ids' => [],
                        'jam_mulai' => substr($entry->jam_mulai, 0, 5),
                        'jam_selesai' => substr($entry->jam_selesai, 0, 5),
                        'base_title' => $entry->label_sesi,
                        'label_sesi' => $entry->label_sesi,
                        'jp_count' => 1,
                        'class_id' => $entry->class_id,
                        'class_name' => $entry->schoolClass?->nama,
                        'subject_id' => $entry->subject_id,
                        'subject_kode' => $entry->subject?->kode,
                        'jenis_entri' => 'tugas_lain',
                        'is_homeroom_auto' => false,
                        'requires_photo' => false,
                        'morning_guide' => null,
                        'source' => 'extra',
                        'is_filled' => true,
                        'entry' => $this->formatEntry($entry),
                    ];
                }
            }
        }

        usort($timeline, fn ($a, $b) => strcmp($a['jam_mulai'], $b['jam_mulai']));

        $homeroomClasses = SchoolClass::where('wali_kelas_id', $teacher->id)
            ->get(['id', 'nama', 'tingkat']);

        $tahfidzGroups = TahfidzGroup::with(['teachers:id,nama_lengkap', 'students:id,nama_lengkap,nis,class_id'])
            ->where('status', 'aktif')
            ->whereIn('jenis', ['iqro_tahfidz', 'alquran_tahfidz'])
            ->where(function ($q) use ($teacher) {
                $q->where('teacher_id', $teacher->id)
                    ->orWhereHas('teachers', fn ($qt) => $qt->where('teachers.id', $teacher->id))
                    ->orWhere(function ($q2) {
                        $q2->whereNull('teacher_id')->whereDoesntHave('teachers');
                    });
            })
            ->orderBy('jenis')
            ->orderBy('nama')
            ->get(['id', 'nama', 'jenis', 'class_id', 'target_juz_atau_jilid', 'teacher_id']);

        $homeroomClassIds = $homeroomClasses->pluck('id')->toArray();
        $calistungGroups = TahfidzGroup::with(['schoolClass:id,nama', 'teachers:id,nama_lengkap', 'students:id,nama_lengkap,nis,class_id'])
            ->where('status', 'aktif')
            ->whereIn('jenis', ['calistung_matrikulasi', 'calistung_akselerasi'])
            ->where(function ($q) use ($teacher, $homeroomClassIds) {
                $q->where('teacher_id', $teacher->id)
                    ->orWhereHas('teachers', fn ($qt) => $qt->where('teachers.id', $teacher->id));
                if (!empty($homeroomClassIds)) {
                    $q->orWhereIn('class_id', $homeroomClassIds);
                }
            })
            ->orderBy('class_id')
            ->orderBy('jenis')
            ->get(['id', 'nama', 'jenis', 'class_id', 'target_juz_atau_jilid', 'teacher_id']);

        return response()->json([
            'success' => true,
            'message' => 'Data jurnal harian guru berhasil diambil.',
            'data' => [
                'tanggal' => $tanggal,
                'hari' => $hari,
                'holiday_info' => $holidayInfo,
                'calendar_events' => $calendarEvents,
                'teacher' => [
                    'id' => $teacher->id,
                    'nama_lengkap' => $teacher->nama_lengkap,
                ],
                'academic_year' => [
                    'id' => $activeYear->id,
                    'nama' => $activeYear->nama,
                ],
                'semester' => $semester ? [
                    'id' => $semester->id,
                    'nama_lengkap' => $semester->nama_lengkap,
                    'status' => $semester->status,
                    'is_locked' => (bool) $semester->is_locked,
                ] : null,
                'homeroom_classes' => $homeroomClasses,
                'tahfidz_groups' => $tahfidzGroups,
                'calistung_groups' => $calistungGroups,
                'journal' => $journal ? [
                    'id' => $journal->id,
                    'status' => $journal->status,
                    'catatan_umum' => $journal->catatan_umum,
                    'submitted_at' => $journal->submitted_at,
                    'reviewed_at' => $journal->reviewed_at,
                ] : null,
                'progress' => [
                    'filled' => $filledCount,
                    'total' => count($timeline),
                ],
                'timeline' => $timeline,
            ],
        ]);
    }

    private function formatEntry(TeacherDailyJournalEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'status' => $entry->status,
            'sub_tipe_tugas' => $entry->sub_tipe_tugas,
            'judul_atau_materi' => $entry->judul_atau_materi,
            'catatan' => $entry->catatan,
            'photo_path' => $entry->photo_path,
            'publish_to_activities' => (bool) $entry->publish_to_activities,
            'teaching_evidence_id' => $entry->teaching_evidence_id,
            'daily_activity_id' => $entry->daily_activity_id,
            'observations_count' => $entry->relationLoaded('observations') ? $entry->observations->count() : 0,
            'students' => $entry->relationLoaded('students')
                ? $entry->students->map(fn ($st) => [
                    'id' => $st->id,
                    'student_id' => $st->student_id,
                    'student_name' => $st->student?->nama_lengkap,
                    'kelompok' => $st->kelompok,
                    'progres' => $st->progres,
                    'nilai' => $st->nilai,
                    'catatan' => $st->catatan,
                    'learning_progress_id' => $st->learning_progress_id,
                ])->values()->all()
                : [],
        ];
    }

    public function storeEntry(Request $request): JsonResponse
    {
        $teacher = $this->resolveTargetTeacher($request);
        if (!$teacher) {
            return response()->json([
                'success' => false,
                'message' => 'Akun ini belum terhubung dengan data guru.',
            ], 422);
        }

        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'entry_key' => ['nullable', 'string', 'max:100'],
            'schedule_ids' => ['nullable'],
            'jam_mulai' => ['required', 'string', 'max:8'],
            'jam_selesai' => ['required', 'string', 'max:8'],
            'label_sesi' => ['required', 'string', 'max:160'],
            'class_id' => ['nullable', 'exists:classes,id'],
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'jenis_entri' => ['required', 'in:kbm,tahfidz,program_pagi,pembiasaan,kokurikuler,madin,tugas_lain'],
            'sub_tipe_tugas' => ['nullable', 'in:tupoksi,tugas_piket,pengembangan_diri,tugas_tambahan,dinas_luar,spiritual_amaliah'],
            'judul_atau_materi' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string'],
            'status' => ['required', 'in:selesai,tugas_lain,dilewati'],
            'publish_to_activities' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'image', 'max:5120'],
            'students' => ['nullable'],
        ]);

        $tanggal = Carbon::parse($validated['tanggal'])->toDateString();
        $activeYear = AcademicYear::getActive();
        if (!$activeYear) {
            return response()->json([
                'success' => false,
                'message' => 'Tahun ajaran aktif tidak ditemukan.',
            ], 422);
        }

        $semester = $this->resolveSemesterForDate($tanggal, $activeYear);
        if ($semester && $semester->is_locked && !$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Semester sudah terkunci. Jurnal harian tidak dapat diubah.',
            ], 422);
        }

        $scheduleIds = $validated['schedule_ids'] ?? [];
        if (is_string($scheduleIds)) {
            $scheduleIds = json_decode($scheduleIds, true) ?: [];
        }
        $studentsInput = $validated['students'] ?? [];
        if (is_string($studentsInput)) {
            $studentsInput = json_decode($studentsInput, true) ?: [];
        }

        $entryKey = $validated['entry_key'] ?: ('extra-' . uniqid());
        $existingJournal = TeacherDailyJournal::where('teacher_id', $teacher->id)
            ->whereDate('tanggal', $tanggal)
            ->first();

        // Kunci edit jika jurnal sudah dikirim/ditinjau (kecuali Admin/Kepsek)
        if (
            $existingJournal
            && in_array($existingJournal->status, ['submitted', 'reviewed'], true)
            && !$request->user()->isAdmin()
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Jurnal harian sudah dikirim/ditinjau dan tidak dapat diubah lagi.',
            ], 422);
        }

        // Validasi kepemilikan schedule_ids agar guru tidak bisa menimpa bukti KBM guru lain
        if (!empty($scheduleIds) && !$request->user()->isAdmin()) {
            $homeroomClassIds = SchoolClass::where('wali_kelas_id', $teacher->id)->pluck('id')->toArray();
            $validIds = Schedule::whereIn('id', array_map('intval', $scheduleIds))
                ->where(function ($q) use ($teacher, $homeroomClassIds) {
                    $q->where('teacher_id', $teacher->id);
                    if (!empty($homeroomClassIds)) {
                        $q->orWhere(function ($q2) use ($homeroomClassIds) {
                            $q2->whereNull('teacher_id')
                                ->whereIn('class_id', $homeroomClassIds)
                                ->whereIn('tipe_kegiatan', ['pembiasaan', 'istirahat']);
                        });
                    }
                })
                ->pluck('id')
                ->toArray();

            if (count($validIds) !== count(array_unique(array_map('intval', $scheduleIds)))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: terdapat jadwal yang bukan milik Anda.',
                ], 403);
            }
        }

        $existingEntry = $existingJournal
            ? TeacherDailyJournalEntry::where('journal_id', $existingJournal->id)
                ->where('entry_key', $entryKey)
                ->first()
            : null;

        // Validasi foto wajib hanya untuk KBM / Madin / Kokurikuler ketika status selesai
        $needsPhoto = in_array($validated['jenis_entri'], ['kbm', 'madin', 'kokurikuler'], true)
            && $validated['status'] === 'selesai';
        if ($needsPhoto && !$request->hasFile('photo') && empty($existingEntry?->photo_path)) {
            return response()->json([
                'success' => false,
                'message' => 'Foto bukti kegiatan wajib dilampirkan untuk sesi KBM, Madin, atau Kokurikuler.',
            ], 422);
        }

        $result = DB::transaction(function () use (
            $request,
            $teacher,
            $activeYear,
            $semester,
            $tanggal,
            $validated,
            $entryKey,
            $scheduleIds,
            $studentsInput,
            $existingEntry
        ) {
            $journal = TeacherDailyJournal::firstOrCreate(
                [
                    'teacher_id' => $teacher->id,
                    'tanggal' => $tanggal,
                ],
                [
                    'academic_year_id' => $activeYear->id,
                    'semester_id' => $semester?->id,
                    'status' => 'draft',
                ]
            );

            $photoPath = $existingEntry?->photo_path;
            if ($request->hasFile('photo')) {
                $oldPhoto = $existingEntry?->photo_path;
                $photoPath = $request->file('photo')->store('daily-journals', 'public');
                if ($oldPhoto && $oldPhoto !== $photoPath && Storage::disk('public')->exists($oldPhoto)) {
                    Storage::disk('public')->delete($oldPhoto);
                }
            }

            $entry = TeacherDailyJournalEntry::updateOrCreate(
                [
                    'journal_id' => $journal->id,
                    'entry_key' => $entryKey,
                ],
                [
                    'schedule_ids' => $scheduleIds,
                    'jam_mulai' => strlen($validated['jam_mulai']) === 5 ? $validated['jam_mulai'] . ':00' : $validated['jam_mulai'],
                    'jam_selesai' => strlen($validated['jam_selesai']) === 5 ? $validated['jam_selesai'] . ':00' : $validated['jam_selesai'],
                    'label_sesi' => $validated['label_sesi'],
                    'class_id' => $validated['class_id'] ?? null,
                    'subject_id' => $validated['subject_id'] ?? null,
                    'jenis_entri' => $validated['jenis_entri'],
                    'sub_tipe_tugas' => $validated['status'] === 'tugas_lain' || $validated['jenis_entri'] === 'tugas_lain'
                        ? ($validated['sub_tipe_tugas'] ?? null)
                        : null,
                    'judul_atau_materi' => $validated['judul_atau_materi'] ?? null,
                    'catatan' => $validated['catatan'] ?? null,
                    'photo_path' => $photoPath,
                    'publish_to_activities' => (bool) ($validated['publish_to_activities'] ?? false),
                    'status' => $validated['status'],
                ]
            );

            // Auto-sync 1: teaching_evidence (KBM / Madin / Kokurikuler)
            if (
                in_array($validated['jenis_entri'], ['kbm', 'madin', 'kokurikuler'], true) &&
                $validated['status'] === 'selesai' &&
                !empty($scheduleIds)
            ) {
                $firstEvidenceId = null;
                foreach ($scheduleIds as $sid) {
                    $ev = TeachingEvidence::updateOrCreate(
                        [
                            'schedule_id' => (int) $sid,
                            'tanggal' => $tanggal,
                        ],
                        [
                            'teacher_id' => $teacher->id,
                            'photo_path' => $photoPath ?: '',
                            'materi_ajar' => $validated['judul_atau_materi'] ?: $validated['label_sesi'],
                            'catatan' => $validated['catatan'] ?? null,
                            'captured_at' => now(),
                            'created_by' => auth()->id(),
                        ]
                    );
                    $firstEvidenceId ??= $ev->id;
                }
                if ($firstEvidenceId && $entry->teaching_evidence_id !== $firstEvidenceId) {
                    $entry->update(['teaching_evidence_id' => $firstEvidenceId]);
                }
            }

            // Auto-sync 2: learning_progress (Tahfidz / Iqro / Program Pagi / Sholat Dhuha / UH KBM)
            $isDhuhaCard = str_contains(strtolower($validated['label_sesi'] ?? ''), 'dhuha');
            $isKbmWithScores = in_array($validated['jenis_entri'], ['kbm', 'madin', 'kokurikuler'], true)
                && is_array($studentsInput)
                && count($studentsInput) > 0;
            if ((in_array($validated['jenis_entri'], ['tahfidz', 'program_pagi'], true) || $isDhuhaCard || $isKbmWithScores) && is_array($studentsInput)) {
                $keepIds = [];
                $kategoriLp = $validated['jenis_entri'] === 'tahfidz'
                    ? 'tahfidz'
                    : ($isDhuhaCard ? 'sholat' : 'akademik');

                foreach ($studentsInput as $row) {
                    if (empty($row['student_id']) || empty($row['progres'])) {
                        continue;
                    }
                    $existingSt = TeacherDailyJournalStudent::where('entry_id', $entry->id)
                        ->where('student_id', (int) $row['student_id'])
                        ->first();

                    $lpData = [
                        'student_id' => (int) $row['student_id'],
                        'teacher_id' => $teacher->id,
                        'class_id' => $validated['class_id'] ?? null,
                        'subject_id' => $validated['subject_id'] ?? null,
                        'tanggal' => $tanggal,
                        'kategori' => $kategoriLp,
                        'capaian' => $row['progres'],
                        'nilai' => $row['nilai'] ?? null,
                        'catatan' => trim(($row['kelompok'] ? "[{$row['kelompok']}] " : '') . ($row['catatan'] ?? '')),
                        'photo_path' => $photoPath,
                        'updated_by' => auth()->id(),
                    ];

                    if ($existingSt && $existingSt->learning_progress_id) {
                        $lp = LearningProgress::find($existingSt->learning_progress_id);
                        if ($lp) {
                            $lp->update($lpData);
                            $lpId = $lp->id;
                        } else {
                            $lpData['created_by'] = auth()->id();
                            $lpId = LearningProgress::create($lpData)->id;
                        }
                    } else {
                        // Cegah duplikasi jika Wali Kelas & guru pendamping mengisi siswa yang sama di hari yang sama
                        $sameDayLp = LearningProgress::where('student_id', (int) $row['student_id'])
                            ->whereDate('tanggal', $tanggal)
                            ->where('kategori', $kategoriLp)
                            ->first();
                        if ($sameDayLp) {
                            $sameDayLp->update($lpData);
                            $lpId = $sameDayLp->id;
                        } else {
                            $lpData['created_by'] = auth()->id();
                            $lpId = LearningProgress::create($lpData)->id;
                        }
                    }

                    $savedSt = TeacherDailyJournalStudent::updateOrCreate(
                        [
                            'entry_id' => $entry->id,
                            'student_id' => (int) $row['student_id'],
                        ],
                        [
                            'kelompok' => $row['kelompok'] ?? null,
                            'progres' => $row['progres'],
                            'nilai' => $row['nilai'] ?? null,
                            'catatan' => $row['catatan'] ?? null,
                            'learning_progress_id' => $lpId,
                        ]
                    );
                    $keepIds[] = $savedSt->id;
                }

                // Hapus baris siswa yang dibuang beserta learning_progress terkait (hindari data yatim)
                $removedRows = TeacherDailyJournalStudent::where('entry_id', $entry->id)
                    ->whereNotIn('id', $keepIds)
                    ->get();
                foreach ($removedRows as $rem) {
                    if ($rem->learning_progress_id) {
                        LearningProgress::where('id', $rem->learning_progress_id)->delete();
                    }
                    $rem->delete();
                }
            }

            // Auto-sync 3: daily_activities (opsional jika toggle diaktifkan)
            if (!empty($validated['publish_to_activities']) && !empty($validated['class_id'])) {
                $actData = [
                    'class_id' => $validated['class_id'],
                    'teacher_id' => $teacher->id,
                    'tanggal' => $tanggal,
                    'judul' => $validated['judul_atau_materi'] ?: $validated['label_sesi'],
                    'deskripsi' => $validated['catatan'] ?: $validated['label_sesi'],
                    'kategori' => in_array($validated['jenis_entri'], ['tahfidz', 'pembiasaan'], true) ? 'ibadah' : 'kbm',
                    'photo_path' => $photoPath,
                    'updated_by' => auth()->id(),
                ];

                if ($entry->daily_activity_id && ($existingAct = DailyActivity::find($entry->daily_activity_id))) {
                    $existingAct->update($actData);
                } else {
                    $actData['created_by'] = auth()->id();
                    $act = DailyActivity::create($actData);
                    $entry->update(['daily_activity_id' => $act->id]);
                }
            }

            return $entry->fresh(['students.student:id,nama_lengkap,nis', 'observations:id,journal_entry_id']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Entri jurnal harian berhasil disimpan.',
            'data' => $this->formatEntry($result),
        ]);
    }

    public function destroyEntry(Request $request, int $id): JsonResponse
    {
        $entry = TeacherDailyJournalEntry::with(['journal.semester', 'students'])->findOrFail($id);
        $teacher = $request->user()->teacher;

        if (!$request->user()->isAdmin() && (!$teacher || $entry->journal->teacher_id !== $teacher->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses untuk menghapus entri ini.',
            ], 403);
        }

        if (!$request->user()->isAdmin()) {
            if ($entry->journal->semester?->is_locked) {
                return response()->json([
                    'success' => false,
                    'message' => 'Semester sudah terkunci. Entri jurnal tidak dapat dihapus.',
                ], 422);
            }
            if (in_array($entry->journal->status, ['submitted', 'reviewed'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Jurnal sudah dikirim/ditinjau. Entri tidak dapat dihapus.',
                ], 422);
            }
        }

        // Bersihkan learning_progress dan daily_activity yang terhubung (cegah data yatim)
        foreach ($entry->students as $st) {
            if ($st->learning_progress_id) {
                LearningProgress::where('id', $st->learning_progress_id)->delete();
            }
        }
        if ($entry->daily_activity_id) {
            DailyActivity::where('id', $entry->daily_activity_id)->delete();
        }

        if ($entry->photo_path && Storage::disk('public')->exists($entry->photo_path)) {
            if (!$entry->teaching_evidence_id) {
                Storage::disk('public')->delete($entry->photo_path);
            }
        }

        $entry->delete();

        return response()->json([
            'success' => true,
            'message' => 'Entri jurnal berhasil dihapus.',
        ]);
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        $journal = TeacherDailyJournal::with('teacher:id,nama_lengkap,user_id')->findOrFail($id);
        $teacher = $request->user()->teacher;

        if (!$request->user()->isAdmin() && (!$teacher || $journal->teacher_id !== $teacher->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses untuk mengirim jurnal ini.',
            ], 403);
        }

        if ($journal->status === 'reviewed') {
            return response()->json([
                'success' => false,
                'message' => 'Jurnal ini sudah ditinjau Kepala Sekolah dan tidak perlu dikirim ulang.',
            ], 422);
        }

        $journal->update([
            'status' => 'submitted',
            'catatan_umum' => $request->input('catatan_umum', $journal->catatan_umum),
            'submitted_at' => now(),
        ]);

        // Kirim notifikasi ke Kepala Sekolah & Admin
        $teacherName = $journal->teacher?->nama_lengkap ?? 'Guru';
        $tanggalStr = Carbon::parse($journal->tanggal)->toDateString();
        $recipients = User::whereIn('role_id', [1, 2])->where('status', 'aktif')->get(['id']);
        foreach ($recipients as $recipient) {
            if ($recipient->id === $request->user()->id) {
                continue;
            }
            InAppNotification::send(
                userId: $recipient->id,
                judul: "Jurnal Harian Diajukan: {$teacherName}",
                isi: "{$teacherName} telah mengajukan jurnal harian tanggal {$tanggalStr}.",
                tipe: 'jurnal',
                targetUrl: "/rekap-jurnal-guru?teacher_id={$journal->teacher_id}&journal_id={$journal->id}"
            );
            \App\Services\WebPushService::sendToUser(
                $recipient->id,
                "Jurnal Harian Diajukan: {$teacherName}",
                "{$teacherName} telah mengajukan jurnal harian tanggal {$tanggalStr}.",
                "/rekap-jurnal-guru?teacher_id={$journal->teacher_id}&journal_id={$journal->id}"
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Jurnal harian berhasil diajukan ke Kepala Sekolah.',
            'data' => $journal->fresh(),
        ]);
    }

    public function listTeachers(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin() && !$request->user()->isPengawas()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Kepala Sekolah / Admin / Pengawas yang dapat mengakses rekap jurnal.',
            ], 403);
        }

        $teachers = Teacher::orderBy('nama_lengkap')->get(['id', 'nama_lengkap', 'nip', 'jabatan']);
        $stats = TeacherDailyJournal::select(
            'teacher_id',
            DB::raw('COUNT(*) as total_journals'),
            DB::raw("SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) as submitted_count"),
            DB::raw("SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_count"),
            DB::raw("SUM(CASE WHEN status = 'reviewed' THEN 1 ELSE 0 END) as reviewed_count"),
            DB::raw('MAX(submitted_at) as last_submitted_at')
        )
            ->groupBy('teacher_id')
            ->get()
            ->keyBy('teacher_id');

        $rows = $teachers->map(function ($t) use ($stats) {
            $st = $stats->get($t->id);
            return [
                'id' => $t->id,
                'nama_lengkap' => $t->nama_lengkap,
                'nip' => $t->nip,
                'jabatan' => $t->jabatan,
                'total_journals' => (int) ($st->total_journals ?? 0),
                'submitted_count' => (int) ($st->submitted_count ?? 0),
                'draft_count' => (int) ($st->draft_count ?? 0),
                'reviewed_count' => (int) ($st->reviewed_count ?? 0),
                'last_submitted_at' => $st->last_submitted_at ?? null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar tendik/guru berhasil diambil.',
            'data' => $rows,
        ]);
    }

    public function teacherJournals(Request $request, int $teacherId): JsonResponse
    {
        $user = $request->user();
        if (!$user->isAdmin() && !$user->isPengawas() && (!$user->teacher || $user->teacher->id !== $teacherId)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $teacher = Teacher::findOrFail($teacherId, ['id', 'nama_lengkap', 'nip', 'jabatan']);
        $query = TeacherDailyJournal::withCount('entries')
            ->where('teacher_id', $teacherId)
            ->orderBy('tanggal', 'desc');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar jurnal harian guru berhasil diambil.',
            'data' => [
                'teacher' => $teacher,
                'journals' => $query->get(),
            ],
        ]);
    }

    public function showJournal(Request $request, int $id): JsonResponse
    {
        $journal = TeacherDailyJournal::with([
            'teacher:id,nama_lengkap,nip,jabatan',
            'semester:id,semester,status',
            'reviewer:id,nama',
            'entries.schoolClass:id,nama',
            'entries.subject:id,kode,nama',
            'entries.students.student:id,nama_lengkap,nis',
            'entries.observations.student:id,nama_lengkap',
        ])->findOrFail($id);

        $user = $request->user();
        if (!$user->isAdmin() && !$user->isPengawas() && (!$user->teacher || $user->teacher->id !== $journal->teacher_id)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail jurnal harian berhasil diambil.',
            'data' => $journal,
        ]);
    }

    public function review(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Kepala Sekolah / Admin yang dapat mengirim catatan jurnal.',
            ], 403);
        }

        $validated = $request->validate([
            'catatan_review' => ['required', 'string', 'max:2000'],
        ], [
            'catatan_review.required' => 'Catatan Kepala Sekolah tidak boleh kosong.',
        ]);

        $journal = TeacherDailyJournal::with('teacher:id,nama_lengkap,user_id')->findOrFail($id);

        $journal->update([
            'status' => 'reviewed',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'catatan_umum' => $validated['catatan_review'],
        ]);

        if ($journal->teacher?->user_id) {
            $tanggalStr = Carbon::parse($journal->tanggal)->toDateString();
            InAppNotification::send(
                userId: $journal->teacher->user_id,
                judul: "Catatan Kepsek pada Jurnal ({$tanggalStr})",
                isi: $validated['catatan_review'],
                tipe: 'jurnal',
                targetUrl: "/jurnal-harian-guru"
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Catatan Kepala Sekolah berhasil dikirim.',
            'data' => $journal->fresh(['reviewer:id,nama']),
        ]);
    }

    public function monitoring(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin() && !$request->user()->isPengawas()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Kepala Sekolah / Admin / Pengawas yang dapat mengakses monitoring jurnal.',
            ], 403);
        }

        $tanggal = Carbon::parse($request->query('tanggal', now()->toDateString()))->toDateString();
        $hari = self::DAY_MAP[Carbon::parse($tanggal)->dayOfWeek] ?? 'senin';
        $activeYear = AcademicYear::getActive();
        $semester = $this->resolveSemesterForDate($tanggal, $activeYear);
        $holidayInfo = SchoolCalendar::checkHoliday($tanggal);
        $overrideEvent = SchoolCalendar::where('is_libur', false)
            ->where('mode_jurnal', 'ganti_semua')
            ->whereDate('tanggal_mulai', '<=', $tanggal)
            ->whereDate('tanggal_selesai', '>=', $tanggal)
            ->first();

        $teachers = Teacher::orderBy('nama_lengkap')->get(['id', 'nama_lengkap', 'nip']);
        $journals = TeacherDailyJournal::withCount('entries')
            ->whereDate('tanggal', $tanggal)
            ->get()
            ->keyBy('teacher_id');

        $rows = [];
        foreach ($teachers as $t) {
            $expected = $holidayInfo['is_holiday']
                ? 0
                : ($overrideEvent ? 1 : ($activeYear ? count($this->buildCardsForTeacher($t, $activeYear, $semester, $hari, $tanggal)) : 0));
            $journal = $journals->get($t->id);
            if ($expected === 0 && !$journal) {
                continue;
            }
            $rows[] = [
                'teacher_id' => $t->id,
                'nama_lengkap' => $t->nama_lengkap,
                'expected_slots' => $expected,
                'filled_entries' => $journal?->entries_count ?? 0,
                'journal_id' => $journal?->id,
                'status' => $holidayInfo['is_holiday'] ? 'libur' : ($journal?->status ?? 'belum_mengisi'),
                'submitted_at' => $journal?->submitted_at,
            ];
        }

        return response()->json([
            'success' => true,
            'message' => 'Rekap monitoring jurnal harian guru berhasil diambil.',
            'data' => [
                'tanggal' => $tanggal,
                'hari' => $hari,
                'holiday_info' => $holidayInfo,
                'teachers' => $rows,
            ],
        ]);
    }
}
