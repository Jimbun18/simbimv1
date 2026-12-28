<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\DiniyahAssessment;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Semester;
use App\Models\Student;
use App\Services\PeriodLockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DiniyahAssessmentController extends Controller
{
    public const SUBJECTS = [
        ['key' => 'tajwid_turutan', 'label' => 'Tajwid', 'arabic' => 'تجويد'],
        ['key' => 'fiqih_tauhid', 'label' => 'Fiqih dan Tauhid', 'arabic' => 'فقه وَتَوْحِيْدٌ'],
        ['key' => 'bahasa_arab', 'label' => 'Bahasa Arab', 'arabic' => 'لغة العربية'],
        ['key' => 'nahwu', 'label' => 'Nahwu', 'arabic' => 'نحو'],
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
            $scores = $a?->scores ?? [];
            if (!isset($scores['bahasa_arab']) && isset($scores['alloghotul_arab'])) {
                $scores['bahasa_arab'] = $scores['alloghotul_arab'];
            }
            return [
                'student_id' => $st->id,
                'nis' => $st->nis ?: '-',
                'nisn' => $st->nisn ?: '-',
                'nama_lengkap' => $st->nama_lengkap,
                'assessment_id' => $a?->id,
                'scores' => $scores,
                'attendance' => $a?->attendance ?? [
                    'sakit' => ['s1' => null, 's2' => null],
                    'izin' => ['s1' => null, 's2' => null],
                    'alpa' => ['s1' => null, 's2' => null],
                ],
                'personality' => $a?->personality ?? [
                    'kelakuan' => ['s1' => 'Baik', 's2' => ''],
                    'kebersihan' => ['s1' => 'Baik', 's2' => ''],
                    'kerajinan' => ['s1' => 'Baik', 's2' => ''],
                ],
                'keputusan' => $a?->keputusan ?? '',
                'keputusan_kelas' => $a?->keputusan_kelas ?? '',
                'kepala_madrasah_nama' => $a?->kepala_madrasah_nama ?? '',
                'tanggal_rapor' => $a?->tanggal_rapor ?? '',
            ];
        })->values();

        $waliName = $schoolClass->homeroomTeacher
            ? trim((string) $schoolClass->homeroomTeacher->nama_lengkap)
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
                'madrasah_nama' => 'Madrasah Diniyah Al-Qudsy',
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
        $semesters = Semester::where('academic_year_id', $academicYearId)->get()->keyBy(fn($s) => strtolower($s->semester));
        $s1Locked = (bool) $semesters->get('gasal')?->is_locked;
        $s2Locked = (bool) $semesters->get('genap')?->is_locked;
        if ($s1Locked && $s2Locked) {
            PeriodLockService::validateSemesterNotLocked($semesters->get('genap') ?? $semesters->get('gasal'));
        }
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
                        'keputusan' => !empty($rec['keputusan']) ? $rec['keputusan'] : null,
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

    public function exportExcel(Request $request)
    {
        $validated = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
        ]);

        $classId = (int) $validated['class_id'];
        $schoolClass = SchoolClass::findOrFail($classId);
        $this->authorizeDiniyahAccess($request, $schoolClass);

        $academicYear = !empty($validated['academic_year_id'])
            ? AcademicYear::find($validated['academic_year_id'])
            : (AcademicYear::getActive() ?? AcademicYear::latest()->first());
        $academicYearId = $academicYear?->id;

        $students = Student::where('class_id', $classId)
            ->where('status', 'aktif')
            ->orderBy('nama_lengkap', 'asc')
            ->get(['id', 'nis', 'nisn', 'nama_lengkap']);

        $assessments = DiniyahAssessment::whereIn('student_id', $students->pluck('id'))
            ->where('academic_year_id', $academicYearId)
            ->get()
            ->keyBy('student_id');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rapor Diniyah');

        $sheet->setCellValue('A1', 'TEMPLATE & DATA NILAI RAPOR DINIYAH - MADRASAH DINIYAH AL QUDSY');
        $sheet->setCellValue('A2', 'Kelas: ' . ($schoolClass->nama ?? '-') . ' | Tahun Pelajaran: ' . ($academicYear?->nama ?? '-'));
        $sheet->getStyle('A1:A2')->getFont()->setBold(true);
        $sheet->getStyle('A1')->getFont()->setSize(12);

        $headers = ['No', 'NISN', 'Nama Santri'];
        foreach (self::SUBJECTS as $subj) {
            $headers[] = "{$subj['label']} (S1)";
        }
        foreach (self::SUBJECTS as $subj) {
            $headers[] = "{$subj['label']} (S2)";
        }
        $headers = array_merge($headers, [
            'Sakit (S1)', 'Sakit (S2)',
            'Izin (S1)', 'Izin (S2)',
            'Alpa (S1)', 'Alpa (S2)',
            'Kelakuan (S1)', 'Kelakuan (S2)',
            'Kebersihan (S1)', 'Kebersihan (S2)',
            'Kerajinan (S1)', 'Kerajinan (S2)',
            'Keputusan', 'Kelas Tujuan',
        ]);

        $headerRow = 4;
        foreach ($headers as $idx => $hText) {
            $colL = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$colL}{$headerRow}", $hText);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D1FAE5']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        $sanitize = function (?string $val): string {
            $s = (string) ($val ?? '');
            if ($s !== '' && in_array($s[0], ['=', '+', '-', '@'], true)) {
                return "'" . $s;
            }
            return $s;
        };

        $row = $headerRow + 1;
        foreach ($students as $idx => $st) {
            $a = $assessments->get($st->id);
            $scores = $a?->scores ?? [];
            $att = $a?->attendance ?? [];
            $pers = $a?->personality ?? [];

            $c = 1;
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($c++) . $row, $idx + 1);
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($c++) . $row, (string) ($st->nisn ?: $st->nis ?: '-'), DataType::TYPE_STRING);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($c++) . $row, $sanitize($st->nama_lengkap));

            foreach (self::SUBJECTS as $subj) {
                $val = $scores[$subj['key']]['s1'] ?? null;
                $colL = Coordinate::stringFromColumnIndex($c++);
                if ($val !== null && $val !== '') {
                    $sheet->setCellValue("{$colL}{$row}", (float) $val);
                }
            }
            foreach (self::SUBJECTS as $subj) {
                $val = $scores[$subj['key']]['s2'] ?? null;
                $colL = Coordinate::stringFromColumnIndex($c++);
                if ($val !== null && $val !== '') {
                    $sheet->setCellValue("{$colL}{$row}", (float) $val);
                }
            }

            foreach (['sakit', 'izin', 'alpa'] as $ak) {
                foreach (['s1', 's2'] as $semKey) {
                    $val = $att[$ak][$semKey] ?? null;
                    $colL = Coordinate::stringFromColumnIndex($c++);
                    if ($val !== null && $val !== '') {
                        $sheet->setCellValue("{$colL}{$row}", (int) $val);
                    }
                }
            }

            foreach (['kelakuan', 'kebersihan', 'kerajinan'] as $pk) {
                $defaultS1 = 'Baik';
                foreach (['s1', 's2'] as $semKey) {
                    $val = $pers[$pk][$semKey] ?? ($semKey === 's1' ? $defaultS1 : '');
                    $colL = Coordinate::stringFromColumnIndex($c++);
                    if ($val !== null && $val !== '') {
                        $sheet->setCellValue("{$colL}{$row}", $sanitize((string) $val));
                    }
                }
            }

            $sheet->setCellValue(Coordinate::stringFromColumnIndex($c++) . $row, $sanitize((string) ($a?->keputusan ?? '')));
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($c++) . $row, $sanitize((string) ($a?->keputusan_kelas ?? '')));

            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $row++;
        }

        $sheet->getColumnDimension('A')->setWidth(5);
        $sheet->getColumnDimension('B')->setWidth(15);
        $sheet->getColumnDimension('C')->setWidth(28);
        for ($i = 4; $i <= count($headers); $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(15);
        }

        $safeClass = preg_replace('/[^A-Za-z0-9_-]/', '_', $schoolClass->nama ?? 'Kelas');
        $filename = "Rapor_Diniyah_{$safeClass}.xlsx";

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importExcel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls'],
            'class_id' => ['required', 'exists:classes,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
        ]);

        $classId = (int) $validated['class_id'];
        $schoolClass = SchoolClass::findOrFail($classId);
        $this->authorizeDiniyahAccess($request, $schoolClass);

        $academicYearId = $validated['academic_year_id'] ?? AcademicYear::getActive()?->id ?? AcademicYear::latest()->value('id');
        $semesters = Semester::where('academic_year_id', $academicYearId)->get()->keyBy(fn($s) => strtolower($s->semester));
        $s1Locked = (bool) $semesters->get('gasal')?->is_locked;
        $s2Locked = (bool) $semesters->get('genap')?->is_locked;
        if ($s1Locked && $s2Locked) {
            PeriodLockService::validateSemesterNotLocked($semesters->get('genap') ?? $semesters->get('gasal'));
        }
        $userId = $request->user()->id;

        $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);

        $headerRowIdx = null;
        foreach ($rows as $rIdx => $r) {
            $joined = strtoupper(implode(' ', array_map(fn($v) => trim((string) $v), $r)));
            if (str_contains($joined, 'NAMA SANTRI') || str_contains($joined, 'NISN')) {
                $headerRowIdx = $rIdx;
                break;
            }
        }

        if ($headerRowIdx === null) {
            return response()->json([
                'success' => false,
                'message' => 'Format Excel tidak dikenali. Pastikan menggunakan template export Rapor Diniyah.',
            ], 422);
        }

        $headerMap = [];
        foreach ($rows[$headerRowIdx] as $cIdx => $hVal) {
            $key = strtolower(preg_replace('/\s+/', ' ', trim((string) $hVal)));
            if ($key !== '') {
                $headerMap[$key] = $cIdx;
            }
        }

        $nisnCol = $headerMap['nisn'] ?? null;
        $namaCol = $headerMap['nama santri'] ?? null;
        if ($nisnCol === null && $namaCol === null) {
            return response()->json([
                'success' => false,
                'message' => 'Kolom NISN atau Nama Santri tidak ditemukan.',
            ], 422);
        }

        $students = Student::where('class_id', $classId)->where('status', 'aktif')->get();

        $parseNum = function (mixed $v): ?float {
            if ($v === null || $v === '') {
                return null;
            }
            $str = str_replace(',', '.', trim((string) $v));
            return is_numeric($str) ? max(0.0, min(100.0, (float) $str)) : null;
        };

        $parseInt = function (mixed $v): ?int {
            if ($v === null || $v === '') {
                return null;
            }
            return is_numeric(trim((string) $v)) ? max(0, (int) round((float) $v)) : null;
        };

        $importedCount = 0;
        DB::transaction(function () use ($rows, $headerRowIdx, $headerMap, $nisnCol, $namaCol, $students, $classId, $academicYearId, $userId, $parseNum, $parseInt, &$importedCount) {
            for ($rIdx = $headerRowIdx + 1; $rIdx < count($rows); $rIdx++) {
                $row = $rows[$rIdx];
                $nisnVal = $nisnCol !== null ? trim((string) ($row[$nisnCol] ?? '')) : '';
                $namaVal = $namaCol !== null ? trim((string) ($row[$namaCol] ?? '')) : '';

                if ($nisnVal === '' && $namaVal === '') {
                    continue;
                }

                $student = null;
                if ($nisnVal !== '' && $nisnVal !== '-') {
                    $student = $students->first(fn($s) => $s->nisn === $nisnVal || $s->nis === $nisnVal);
                }
                if (!$student && $namaVal !== '') {
                    $needle = strtolower($namaVal);
                    $student = $students->first(fn($s) => strtolower(trim($s->nama_lengkap)) === $needle);
                }
                if (!$student) {
                    continue;
                }

                $existing = DiniyahAssessment::where('student_id', $student->id)
                    ->where('academic_year_id', $academicYearId)
                    ->first();

                $scores = $existing?->scores ?? [];
                foreach (self::SUBJECTS as $subj) {
                    $k1 = strtolower("{$subj['label']} (S1)");
                    $k2 = strtolower("{$subj['label']} (S2)");
                    $s1 = array_key_exists($k1, $headerMap) ? $parseNum($row[$headerMap[$k1]] ?? null) : ($scores[$subj['key']]['s1'] ?? null);
                    $s2 = array_key_exists($k2, $headerMap) ? $parseNum($row[$headerMap[$k2]] ?? null) : ($scores[$subj['key']]['s2'] ?? null);
                    $scores[$subj['key']] = ['s1' => $s1, 's2' => $s2];
                }

                $att = $existing?->attendance ?? [];
                foreach (['sakit' => 'Sakit', 'izin' => 'Izin', 'alpa' => 'Alpa'] as $ak => $al) {
                    $k1 = strtolower("{$al} (S1)");
                    $k2 = strtolower("{$al} (S2)");
                    $att[$ak] = [
                        's1' => array_key_exists($k1, $headerMap) ? $parseInt($row[$headerMap[$k1]] ?? null) : ($att[$ak]['s1'] ?? null),
                        's2' => array_key_exists($k2, $headerMap) ? $parseInt($row[$headerMap[$k2]] ?? null) : ($att[$ak]['s2'] ?? null),
                    ];
                }

                $pers = $existing?->personality ?? [];
                foreach (['kelakuan' => 'Kelakuan', 'kebersihan' => 'Kebersihan', 'kerajinan' => 'Kerajinan'] as $pk => $pl) {
                    $k1 = strtolower("{$pl} (S1)");
                    $k2 = strtolower("{$pl} (S2)");
                    $pers[$pk] = [
                        's1' => array_key_exists($k1, $headerMap) ? trim((string) ($row[$headerMap[$k1]] ?? '')) : ($pers[$pk]['s1'] ?? 'Baik'),
                        's2' => array_key_exists($k2, $headerMap) ? trim((string) ($row[$headerMap[$k2]] ?? '')) : ($pers[$pk]['s2'] ?? ''),
                    ];
                }

                $kepCol = $headerMap['keputusan'] ?? null;
                $klsCol = $headerMap['kelas tujuan'] ?? null;
                $kepVal = $kepCol !== null ? strtolower(trim((string) ($row[$kepCol] ?? ''))) : ($existing?->keputusan ?? '');
                if (!in_array($kepVal, ['naik', 'tinggal'], true)) {
                    $kepVal = null;
                }
                $klsVal = $klsCol !== null ? trim((string) ($row[$klsCol] ?? '')) : ($existing?->keputusan_kelas ?? '');

                DiniyahAssessment::updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'academic_year_id' => $academicYearId,
                    ],
                    [
                        'class_id' => $classId,
                        'scores' => $scores,
                        'attendance' => $att,
                        'personality' => $pers,
                        'keputusan' => $kepVal,
                        'keputusan_kelas' => $klsVal !== '' ? $klsVal : null,
                        'kepala_madrasah_nama' => $existing?->kepala_madrasah_nama,
                        'tanggal_rapor' => $existing?->tanggal_rapor,
                        'created_by' => $existing?->created_by ?? $userId,
                        'updated_by' => $userId,
                    ]
                );
                $importedCount++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Import Excel berhasil untuk {$importedCount} santri.",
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
