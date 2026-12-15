<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\DiniyahAssessment;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DiniyahAssessmentController extends Controller
{
    public const SUBJECTS = [
        ['key' => 'tajwid_turutan', 'label' => 'Tajwid dan Turutan', 'arabic' => 'تجويد'],
        ['key' => 'fiqih_tauhid', 'label' => 'Fiqih dan Tauhid', 'arabic' => 'تَوْحِيْدٌ فقه'],
        ['key' => 'alloghotul_arab', 'label' => 'Alloghotul / Bahasa Arab', 'arabic' => 'اللغة'],
        ['key' => 'nahwu', 'label' => 'Nahwu', 'arabic' => 'نحو'],
        ['key' => 'sorof', 'label' => 'Sorof', 'arabic' => 'صرف'],
        ['key' => 'khot', 'label' => 'Khot', 'arabic' => 'خط'],
    ];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
        ]);

        $classId = (int) $validated['class_id'];
        $schoolClass = SchoolClass::with('homeroomTeacher')->findOrFail($classId);
        $this->authorizeDiniyahAccess($request, $schoolClass);

        $academicYearId = $validated['academic_year_id'] ?? AcademicYear::getActive()?->id ?? AcademicYear::latest()->value('id');
        $academicYear = AcademicYear::find($academicYearId);
        $schoolProfile = SchoolProfile::first();

        $students = Student::where('class_id', $classId)
            ->where('status', 'aktif')
            ->orderBy('nama_lengkap', 'asc')
            ->get(['id', 'nis', 'nisn', 'nama_lengkap']);

        $assessments = DiniyahAssessment::whereIn('student_id', $students->pluck('id'))
            ->where('academic_year_id', $academicYearId)
            ->get()
            ->keyBy('student_id');

        $rows = $students->map(function ($st) use ($assessments) {
            $a = $assessments->get($st->id);
            return [
                'student_id' => $st->id,
                'nis' => $st->nis ?: '-',
                'nisn' => $st->nisn ?: '-',
                'nama_lengkap' => $st->nama_lengkap,
                'assessment_id' => $a?->id,
                'scores' => $a?->scores ?? [],
                'attendance' => $a?->attendance ?? [
                    'sakit' => ['s1' => null, 's2' => null],
                    'izin' => ['s1' => null, 's2' => null],
                    'alpa' => ['s1' => null, 's2' => null],
                ],
                'personality' => $a?->personality ?? [
                    'kelakuan' => ['s1' => 'Baik', 's2' => 'Baik'],
                    'kebersihan' => ['s1' => 'Baik', 's2' => 'Baik'],
                    'kerajinan' => ['s1' => 'Baik', 's2' => 'Baik'],
                ],
                'keputusan' => $a?->keputusan ?? 'naik',
                'keputusan_kelas' => $a?->keputusan_kelas ?? '',
                'kepala_madrasah_nama' => $a?->kepala_madrasah_nama ?? '',
                'tanggal_rapor' => $a?->tanggal_rapor ?? '',
            ];
        })->values();

        $waliName = $schoolClass->homeroomTeacher
            ? trim(implode(' ', array_filter([
                $schoolClass->homeroomTeacher->gelar_depan,
                $schoolClass->homeroomTeacher->nama_lengkap,
                $schoolClass->homeroomTeacher->gelar_belakang,
            ])))
            : '';

        return response()->json([
            'success' => true,
            'data' => [
                'class' => [
                    'id' => $schoolClass->id,
                    'nama' => $schoolClass->nama,
                    'tingkat' => (int) $schoolClass->tingkat,
                    'wali_kelas_nama' => $waliName,
                ],
                'academic_year' => $academicYear ? ['id' => $academicYear->id, 'nama' => $academicYear->nama] : null,
                'madrasah_nama' => $schoolProfile?->nama_sekolah ?: 'Madrasah Diniyah Takmiliyah SDI Bina Insan Mandiri',
                'subjects' => self::SUBJECTS,
                'students' => $rows,
            ],
        ]);
    }

    public function saveBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'exists:students,id'],
            'records.*.scores' => ['nullable', 'array'],
            'records.*.attendance' => ['nullable', 'array'],
            'records.*.personality' => ['nullable', 'array'],
            'records.*.keputusan' => ['nullable', 'string', 'max:30'],
            'records.*.keputusan_kelas' => ['nullable', 'string', 'max:50'],
            'records.*.kepala_madrasah_nama' => ['nullable', 'string', 'max:150'],
            'records.*.tanggal_rapor' => ['nullable', 'string', 'max:120'],
        ]);

        $classId = (int) $validated['class_id'];
        $schoolClass = SchoolClass::findOrFail($classId);
        $this->authorizeDiniyahAccess($request, $schoolClass);

        $academicYearId = $validated['academic_year_id'] ?? AcademicYear::getActive()?->id ?? AcademicYear::latest()->value('id');
        $userId = $request->user()->id;

        DB::transaction(function () use ($validated, $classId, $academicYearId, $userId) {
            foreach ($validated['records'] as $rec) {
                $existing = DiniyahAssessment::where('student_id', $rec['student_id'])
                    ->where('academic_year_id', $academicYearId)
                    ->first();

                DiniyahAssessment::updateOrCreate(
                    [
                        'student_id' => $rec['student_id'],
                        'academic_year_id' => $academicYearId,
                    ],
                    [
                        'class_id' => $classId,
                        'scores' => $rec['scores'] ?? [],
                        'attendance' => $rec['attendance'] ?? [],
                        'personality' => $rec['personality'] ?? [],
                        'keputusan' => $rec['keputusan'] ?? 'naik',
                        'keputusan_kelas' => $rec['keputusan_kelas'] ?? null,
                        'kepala_madrasah_nama' => $rec['kepala_madrasah_nama'] ?? null,
                        'tanggal_rapor' => $rec['tanggal_rapor'] ?? null,
                        'created_by' => $existing?->created_by ?? $userId,
                        'updated_by' => $userId,
                    ]
                );
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Data Rapor Diniyah berhasil disimpan untuk ' . count($validated['records']) . ' santri.',
        ]);
    }

    private function authorizeDiniyahAccess(Request $request, SchoolClass $schoolClass): void
    {
        if ((int) $schoolClass->tingkat < 4) {
            abort(422, 'Rapor Diniyah hanya diperuntukkan bagi Kelas 4, 5, dan 6.');
        }

        $user = $request->user();
        if (!$user) {
            abort(401);
        }
        if ($user->isAdmin() || $user->role === 'pengawas') {
            return;
        }
        if ($user->isTeacher() && $user->teacher && $schoolClass->wali_kelas_id === $user->teacher->id) {
            return;
        }
        abort(403, 'Akses terbatas: Rapor Diniyah hanya dapat diakses oleh Wali Kelas 4–6 yang bersangkutan, Kepala Sekolah, dan Staf Admin.');
    }
}
