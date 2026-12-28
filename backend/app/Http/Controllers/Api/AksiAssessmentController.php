<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AksiAssessment;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Semester;
use App\Models\Student;
use App\Services\PeriodLockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AksiAssessmentController extends Controller
{
    /**
     * Daftar kompetensi resmi Rapor AKSI per tingkat kelas (Kelas 1 - 6).
     */
    public static function getTemplateForTingkat(int $tingkat): array
    {
        $suratByTingkat = [
            1 => [
                ['key' => 'surat_an_naba', 'label' => 'An Naba'],
                ['key' => 'surat_an_naziat', 'label' => "An Nazi'at"],
            ],
            2 => [
                ['key' => 'surat_al_muthaffifin', 'label' => 'Al-Muthaffifin'],
                ['key' => 'surat_al_insyiqaq', 'label' => 'Al-Insyiqaq'],
                ['key' => 'surat_al_buruj', 'label' => 'Al-Buruj'],
                ['key' => 'surat_at_tariq', 'label' => 'At-Tariq'],
            ],
            3 => [
                ['key' => 'surat_al_muzzammil', 'label' => 'Al-Muzzammil'],
                ['key' => 'surat_al_muddatstsir', 'label' => 'Al-Muddatstsir'],
            ],
            4 => [
                ['key' => 'surat_al_muzzammil', 'label' => 'Al-Muzzammil'],
                ['key' => 'surat_al_mujadilah', 'label' => 'Al-Mujadilah 1-15'],
            ],
        ];

        $suratItems = $suratByTingkat[$tingkat] ?? $suratByTingkat[4];

        $categories = [
            [
                'no' => '1',
                'kategori' => 'Iqro/ Al Quran',
                'items' => [
                    ['key' => 'iqro_alquran', 'label' => 'Iqro/ Al Quran'],
                ],
            ],
        ];

        if ($tingkat === 1) {
            $categories[] = [
                'no' => '2',
                'kategori' => 'Doa',
                'items' => [
                    ['key' => 'doa_sebelum_berpakaian', 'label' => 'Sebelum Berpakaian'],
                    ['key' => 'doa_setelah_berpakaian', 'label' => 'Setelah Berpakaian'],
                    ['key' => 'doa_masuk_kamar_mandi', 'label' => 'Masuk Kamar Mandi'],
                    ['key' => 'doa_keluar_kamar_mandi', 'label' => 'Keluar Kamar Mandi'],
                ],
            ];
        }

        $nextNo = $tingkat === 1 ? 3 : 2;

        $categories[] = [
            'no' => (string) $nextNo++,
            'kategori' => 'Surat',
            'items' => $suratItems,
        ];

        $categories[] = [
            'no' => (string) $nextNo++,
            'kategori' => 'Wudlu',
            'items' => [
                ['key' => 'wudlu_gerakan', 'label' => 'Gerakan Wudlu'],
                ['key' => 'wudlu_doa', 'label' => "Do'a Setelah Wudlu"],
            ],
        ];

        $categories[] = [
            'no' => (string) $nextNo,
            'kategori' => 'Sholat',
            'items' => [
                ['key' => 'sholat_gerakan', 'label' => 'Gerakan Sholat'],
                ['key' => 'sholat_doa', 'label' => "Do'a/ Bacaan Sholat"],
            ],
        ];

        return $categories;
    }

    /**
     * Ambil daftar siswa & nilai AKSI per kelas, tahun ajaran, dan semester.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'semester' => ['nullable', 'string', 'in:Gasal,Genap,1,2'],
        ]);

        $classId = (int) $validated['class_id'];
        $this->authorizeAksiAccess($request, $classId);
        $academicYearId = $validated['academic_year_id'] ?? AcademicYear::getActive()?->id ?? AcademicYear::latest()->value('id');
        $semester = in_array($validated['semester'] ?? 'Gasal', ['2', 'Genap'], true) ? 'Genap' : 'Gasal';

        $schoolClass = SchoolClass::with('homeroomTeacher')->findOrFail($classId);
        $tingkat = (int) ($schoolClass->tingkat ?: 1);
        $template = self::getTemplateForTingkat($tingkat);

        $students = Student::where('class_id', $classId)
            ->where('status', 'aktif')
            ->orderBy('nama_lengkap', 'asc')
            ->get(['id', 'nis', 'nisn', 'nama_lengkap', 'nama_panggilan', 'jenis_kelamin']);

        $assessments = AksiAssessment::whereIn('student_id', $students->pluck('id'))
            ->where('academic_year_id', $academicYearId)
            ->where('semester', $semester)
            ->get()
            ->keyBy('student_id');

        $rows = $students->map(function ($st) use ($assessments) {
            $a = $assessments->get($st->id);
            return [
                'student_id' => $st->id,
                'nis' => $st->nis,
                'nisn' => $st->nisn,
                'nama_lengkap' => $st->nama_lengkap,
                'nama_panggilan' => $st->nama_panggilan,
                'assessment_id' => $a?->id,
                'no_surat' => $a?->no_surat ?? '',
                'scores' => $a?->scores ?? [],
                'jumlah' => $a?->jumlah,
                'indeks_prestasi' => $a?->indeks_prestasi,
                'predikat' => $a?->predikat,
                'keterangan' => $a?->keterangan ?? '',
                'tanggal_rapor' => $a?->tanggal_rapor ?? '',
            ];
        });

        $schoolProfile = SchoolProfile::with('headmaster')->first();
        $kepalaSekolahNama = $schoolProfile?->headmaster?->nama_lengkap ?? 'Yuniatul Inayah, A.Md., S.Pd.';
        $kepalaSekolahNip = $schoolProfile?->headmaster?->nip ?? $schoolProfile?->headmaster?->niy ?? null;

        return response()->json([
            'success' => true,
            'message' => 'Data Rapor AKSI berhasil dimuat.',
            'data' => [
                'class' => $schoolClass,
                'academic_year_id' => $academicYearId,
                'semester' => $semester,
                'tingkat' => $tingkat,
                'kepala_sekolah_nama' => $kepalaSekolahNama,
                'kepala_sekolah_nip' => $kepalaSekolahNip,
                'template' => $template,
                'students' => $rows,
            ],
        ]);
    }

    /**
     * Simpan nilai AKSI secara batch untuk 1 kelas.
     */
    public function saveBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'semester' => ['nullable', 'string', 'in:Gasal,Genap,1,2'],
            'records' => ['required', 'array'],
            'records.*.student_id' => ['required', 'exists:students,id'],
            'records.*.no_surat' => ['nullable', 'string', 'max:100'],
            'records.*.scores' => ['nullable', 'array'],
            'records.*.keterangan' => ['nullable', 'string'],
            'records.*.tanggal_rapor' => ['nullable', 'string', 'max:100'],
        ]);

        $classId = (int) $validated['class_id'];
        $this->authorizeAksiAccess($request, $classId);
        $academicYearId = $validated['academic_year_id'] ?? AcademicYear::getActive()?->id ?? AcademicYear::latest()->value('id');
        $semester = in_array($validated['semester'] ?? 'Gasal', ['2', 'Genap'], true) ? 'Genap' : 'Gasal';
        $semModel = Semester::where('academic_year_id', $academicYearId)
            ->where('semester', strtolower($semester))
            ->first();
        if ($semModel) {
            PeriodLockService::validateSemesterNotLocked($semModel);
        }
        $userId = $request->user()?->id;

        $schoolClass = SchoolClass::findOrFail($classId);
        $template = self::getTemplateForTingkat((int) ($schoolClass->tingkat ?: 1));
        $allKeys = collect($template)->flatMap(fn($cat) => collect($cat['items'])->pluck('key'))->all();

        DB::beginTransaction();
        try {
            $saved = 0;
            foreach ($validated['records'] as $rec) {
                $rawScores = is_array($rec['scores'] ?? null) ? $rec['scores'] : [];
                $normalizedScores = [];
                $numericValues = [];

                foreach ($allKeys as $key) {
                    $entry = $rawScores[$key] ?? null;
                    $angka = null;
                    $huruf = null;

                    if (is_array($entry)) {
                        $angka = isset($entry['angka']) && is_numeric($entry['angka']) ? (float) $entry['angka'] : null;
                        $huruf = isset($entry['huruf']) && trim((string) $entry['huruf']) !== '' ? trim((string) $entry['huruf']) : null;
                    } elseif (is_numeric($entry)) {
                        $angka = (float) $entry;
                    }

                    if ($angka !== null && $huruf === null) {
                        $huruf = AksiAssessment::scoreToLetter($angka);
                    }
                    if ($angka !== null) {
                        $numericValues[] = $angka;
                    }

                    $normalizedScores[$key] = [
                        'angka' => $angka,
                        'huruf' => $huruf,
                    ];
                }

                $count = count($numericValues);
                $jumlah = $count > 0 ? round(array_sum($numericValues), 2) : null;
                $ip = $count > 0 ? round($jumlah / $count, 3) : null;
                $predikat = AksiAssessment::ipToPredikat($ip);

                AksiAssessment::updateOrCreate(
                    [
                        'student_id' => (int) $rec['student_id'],
                        'academic_year_id' => $academicYearId,
                        'semester' => $semester,
                    ],
                    [
                        'class_id' => $classId,
                        'no_surat' => $rec['no_surat'] ?? null,
                        'scores' => $normalizedScores,
                        'jumlah' => $jumlah,
                        'indeks_prestasi' => $ip,
                        'predikat' => $predikat,
                        'keterangan' => $rec['keterangan'] ?? null,
                        'tanggal_rapor' => $rec['tanggal_rapor'] ?? null,
                        'updated_by' => $userId,
                        'created_by' => $userId,
                    ]
                );
                $saved++;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Nilai Rapor AKSI untuk {$saved} siswa berhasil disimpan.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan nilai AKSI: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Export Excel Rapor AKSI per kelas (format sama dengan AKSI 26.27.xlsx).
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'semester' => ['nullable', 'string', 'in:Gasal,Genap,1,2'],
        ]);

        $classId = (int) $validated['class_id'];
        $this->authorizeAksiAccess($request, $classId);
        $academicYearId = $validated['academic_year_id'] ?? AcademicYear::getActive()?->id ?? AcademicYear::latest()->value('id');
        $semester = in_array($validated['semester'] ?? 'Gasal', ['2', 'Genap'], true) ? 'Genap' : 'Gasal';

        $schoolClass = SchoolClass::findOrFail($classId);
        $academicYear = AcademicYear::find($academicYearId);
        $tingkat = (int) ($schoolClass->tingkat ?: 1);
        $template = self::getTemplateForTingkat($tingkat);

        $students = Student::where('class_id', $classId)
            ->where('status', 'aktif')
            ->orderBy('nama_lengkap', 'asc')
            ->get();

        $assessments = AksiAssessment::whereIn('student_id', $students->pluck('id'))
            ->where('academic_year_id', $academicYearId)
            ->where('semester', $semester)
            ->get()
            ->keyBy('student_id');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('AKSI ' . $tingkat);

        // Header Judul
        $sheet->setCellValue('A1', 'LEMBAR PENILAIAN AKSI');
        $sheet->setCellValue('A2', 'SD ISLAM BINA INSAN MANDIRI PURWOKERTO');
        $semLabel = $semester === 'Gasal' ? 'Ganjil' : 'Genap';
        $sheet->setCellValue('A3', 'TAHUN AJARAN ' . ($academicYear?->nama ?? '2026/2027') . ' (' . strtoupper($semLabel) . ')');
        $sheet->setCellValue('A4', 'KELAS : ' . ($schoolClass->nama ?? $tingkat));

        $sheet->getStyle('A1:A4')->getFont()->setBold(true);
        $sheet->getStyle('A1')->getFont()->setSize(13);

        // Header Tabel (Baris 5 & 6)
        $sheet->setCellValue('A5', 'No');
        $sheet->setCellValue('B5', 'Kompetensi');
        $sheet->mergeCells('A5:A6');
        $sheet->mergeCells('B5:B6');

        $colIdx = 3; // C
        foreach ($students as $st) {
            $col1 = Coordinate::stringFromColumnIndex($colIdx);
            $col2 = Coordinate::stringFromColumnIndex($colIdx + 1);
            $displayName = $st->nama_panggilan ?: explode(' ', trim($st->nama_lengkap))[0];
            $sheet->setCellValue($col1 . '5', strtoupper($displayName) . ' (' . $st->nama_lengkap . ')');
            $sheet->mergeCells("{$col1}5:{$col2}5");
            $sheet->setCellValue($col1 . '6', 'Angka');
            $sheet->setCellValue($col2 . '6', 'Huruf');
            $sheet->getColumnDimension($col1)->setWidth(9);
            $sheet->getColumnDimension($col2)->setWidth(8);
            $colIdx += 2;
        }

        $lastCol = Coordinate::stringFromColumnIndex(max(2, $colIdx - 1));
        $sheet->getStyle("A5:{$lastCol}6")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D1FAE5']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(32);

        $row = 7;
        $firstItemRow = null;
        $lastItemRow = null;
        $totalItems = 0;

        foreach ($template as $cat) {
            $sheet->setCellValue("A{$row}", $cat['no'] . '.');
            $sheet->setCellValue("B{$row}", $cat['kategori']);
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            $row++;

            $letterIdx = 0;
            foreach ($cat['items'] as $item) {
                $prefix = chr(97 + $letterIdx) . '. ';
                $letterIdx++;
                $sheet->setCellValue("B{$row}", $prefix . $item['label']);

                if ($firstItemRow === null) {
                    $firstItemRow = $row;
                }
                $lastItemRow = $row;
                $totalItems++;

                $cIdx = 3;
                foreach ($students as $st) {
                    $a = $assessments->get($st->id);
                    $entry = $a?->scores[$item['key']] ?? null;
                    $angka = is_array($entry) ? ($entry['angka'] ?? null) : null;
                    $huruf = is_array($entry) ? ($entry['huruf'] ?? null) : null;

                    $c1 = Coordinate::stringFromColumnIndex($cIdx);
                    $c2 = Coordinate::stringFromColumnIndex($cIdx + 1);
                    if ($angka !== null) {
                        $sheet->setCellValue("{$c1}{$row}", $angka);
                    }
                    if ($huruf !== null) {
                        $sheet->setCellValue("{$c2}{$row}", $huruf);
                    }
                    $cIdx += 2;
                }

                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                $row++;
            }
        }

        // Baris Jumlah, Rata-Rata, Predikat
        $jumlahRow = $row + 1;
        $rataRow = $row + 2;
        $predRow = $row + 3;

        $sheet->setCellValue("B{$jumlahRow}", 'Jumlah');
        $sheet->setCellValue("B{$rataRow}", 'Rata-Rata');
        $sheet->setCellValue("B{$predRow}", 'Predikat');

        $cIdx = 3;
        foreach ($students as $st) {
            $a = $assessments->get($st->id);
            $c1 = Coordinate::stringFromColumnIndex($cIdx);
            $c2 = Coordinate::stringFromColumnIndex($cIdx + 1);
            if ($firstItemRow && $lastItemRow) {
                $sheet->setCellValue("{$c1}{$jumlahRow}", "=SUM({$c1}{$firstItemRow}:{$c1}{$lastItemRow})");
                $sheet->setCellValue("{$c1}{$rataRow}", "=AVERAGE({$c1}{$firstItemRow}:{$c1}{$lastItemRow})");
            }
            $sheet->setCellValue("{$c1}{$predRow}", $a?->predikat ?? '');
            $sheet->mergeCells("{$c1}{$predRow}:{$c2}{$predRow}");
            $cIdx += 2;
        }
        $sheet->getStyle("A{$jumlahRow}:{$lastCol}{$predRow}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        // Tabel Kriteria Penilaian
        $kRow = $predRow + 2;
        $sheet->setCellValue("B{$kRow}", 'KRITERIA PENILAIAN');
        $sheet->getStyle("B{$kRow}")->getFont()->setBold(true);
        $kriteria = [
            ['Hafal dan Lancar', '4.0', 'A', 'Mumtaz'],
            ['Hafal dengan dibantu (2)', '3.7', 'A-', 'Mumtaz'],
            ['Hafal dengan dibantu (3-5)', '3.5', 'B+', 'Jayyid Jiddan'],
            ['Cukup Hafal dengan dibantu (6)', '3.0', 'B', 'Jayyid'],
            ['Tidak Hafal', '2.0', 'C', 'Maqbul'],
        ];
        foreach ($kriteria as $i => $kr) {
            $r = $kRow + 1 + $i;
            $sheet->setCellValue("B{$r}", $kr[0]);
            $sheet->setCellValue("C{$r}", $kr[1]);
            $sheet->setCellValue("D{$r}", $kr[2]);
            $sheet->setCellValue("E{$r}", $kr[3]);
        }

        $safeClass = preg_replace('/[^A-Za-z0-9_-]/', '_', $schoolClass->nama ?? 'Kelas_' . $tingkat);
        $filename = "Rapor_AKSI_{$safeClass}_{$semLabel}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Import Excel Rapor AKSI per kelas (mendukung file export sistem maupun format AKSI 26.27.xlsx).
     */
    public function importExcel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'semester' => ['nullable', 'string', 'in:Gasal,Genap,1,2'],
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        $classId = (int) $validated['class_id'];
        $this->authorizeAksiAccess($request, $classId);
        $academicYearId = $validated['academic_year_id'] ?? AcademicYear::getActive()?->id ?? AcademicYear::latest()->value('id');
        $semester = in_array($validated['semester'] ?? 'Gasal', ['2', 'Genap'], true) ? 'Genap' : 'Gasal';
        $semModel = Semester::where('academic_year_id', $academicYearId)
            ->where('semester', strtolower($semester))
            ->first();
        if ($semModel) {
            PeriodLockService::validateSemesterNotLocked($semModel);
        }
        $userId = $request->user()?->id;

        $schoolClass = SchoolClass::findOrFail($classId);
        $tingkat = (int) ($schoolClass->tingkat ?: 1);
        $template = self::getTemplateForTingkat($tingkat);

        // Peta label ternormalisasi -> key kompetensi
        $labelToKey = [];
        foreach ($template as $cat) {
            foreach ($cat['items'] as $item) {
                $labelToKey[self::normalizeLabel($item['label'])] = $item['key'];
            }
        }
        // Alias umum dari file AKSI 26.27.xlsx
        $aliases = [
            'annaziat' => 'surat_an_naziat',
            'annaba' => 'surat_an_naba',
            'almuthafiffin' => 'surat_al_muthaffifin',
            'alinsiqaq' => 'surat_al_insyiqaq',
            'alburuj' => 'surat_al_buruj',
            'attariq' => 'surat_at_tariq',
            'almuzzammil' => 'surat_al_muzzammil',
            'almudatsir' => 'surat_al_muddatstsir',
            'almuddatstsir' => 'surat_al_muddatstsir',
            'almujadilah115' => 'surat_al_mujadilah',
            'almujadilah' => 'surat_al_mujadilah',
            'iqroalquran' => 'iqro_alquran',
            'sebelumberpakaian' => 'doa_sebelum_berpakaian',
            'setelahberpakaian' => 'doa_setelah_berpakaian',
            'masukkamarmandi' => 'doa_masuk_kamar_mandi',
            'keluarkamarmandi' => 'doa_keluar_kamar_mandi',
            'gerakanwudlu' => 'wudlu_gerakan',
            'niatwudlu' => 'wudlu_gerakan',
            'doasetelahwudlu' => 'wudlu_doa',
            'gerakansholat' => 'sholat_gerakan',
            'doabacaansholat' => 'sholat_doa',
            'niat' => 'sholat_doa',
            'takbiratulihram' => 'sholat_gerakan',
            'doaiftitah' => 'sholat_doa',
            'suratalfatihah' => 'sholat_doa',
            'ruku' => 'sholat_gerakan',
            'itidal' => 'sholat_gerakan',
            'sujud' => 'sholat_gerakan',
            'dudukdiantaraduasujud' => 'sholat_gerakan',
            'tahiyat' => 'sholat_doa',
            'salam' => 'sholat_gerakan',
            'dzikirdandoa' => 'sholat_doa',
        ];
        $labelToKey = array_merge($aliases, $labelToKey);

        $spreadsheet = IOFactory::load($request->file('file')->getRealPath());

        // Pilih sheet yang sesuai tingkat (misal "AKSI 1") atau fallback ke sheet aktif
        $sheet = $spreadsheet->getSheetByName("AKSI {$tingkat}") ?? $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        // Cari baris header "Kompetensi"
        $headerRowIdx = null;
        foreach ($rows as $rIdx => $r) {
            if (isset($r[1]) && stripos(trim((string) $r[1]), 'Kompetensi') !== false) {
                $headerRowIdx = $rIdx;
                break;
            }
        }

        if ($headerRowIdx === null) {
            return response()->json([
                'success' => false,
                'message' => 'Format Excel tidak dikenali: header kolom "Kompetensi" tidak ditemukan.',
            ], 422);
        }

        $students = Student::where('class_id', $classId)
            ->where('status', 'aktif')
            ->get();

        // Petakan kolom Excel ke student_id
        $headerRow = $rows[$headerRowIdx];
        $colStudentMap = []; // colIndex => Student
        $maxCol = count($headerRow);

        for ($c = 2; $c < $maxCol; $c += 2) {
            $rawName = trim((string) ($headerRow[$c] ?? ''));
            if ($rawName === '') {
                continue;
            }
            $matched = self::matchStudent($rawName, $students);
            if ($matched) {
                $colStudentMap[$c] = $matched;
            }
        }

        if (empty($colStudentMap)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada nama siswa pada header Excel yang cocok dengan siswa di kelas ini.',
            ], 422);
        }

        // Petakan baris kompetensi
        $rowKeyMap = []; // rowIndex => key
        for ($rIdx = $headerRowIdx + 1; $rIdx < count($rows); $rIdx++) {
            $label = trim((string) ($rows[$rIdx][1] ?? ''));
            if ($label === '' || stripos($label, 'Jumlah') !== false || stripos($label, 'Rata-Rata') !== false || stripos($label, 'KRITERIA') !== false) {
                if (stripos($label, 'Jumlah') !== false) {
                    break;
                }
                continue;
            }
            $norm = self::normalizeLabel($label);
            if (isset($labelToKey[$norm])) {
                $rowKeyMap[$rIdx] = $labelToKey[$norm];
            }
        }

        DB::beginTransaction();
        try {
            $importedCount = 0;
            foreach ($colStudentMap as $colIdx => $student) {
                $groupedAngles = [];
                $groupedLetters = [];

                foreach ($rowKeyMap as $rIdx => $key) {
                    $raw1 = $rows[$rIdx][$colIdx] ?? null;
                    $raw2 = $rows[$rIdx][$colIdx + 1] ?? null;

                    $angka = self::parseScore($raw1);
                    $huruf = is_string($raw2) && trim($raw2) !== '' ? trim($raw2) : null;

                    // Antisipasi jika di Excel posisi Angka & Huruf tertukar (seperti di AKSI 4 beberapa siswa)
                    if ($angka === null && self::parseScore($raw2) !== null) {
                        $angka = self::parseScore($raw2);
                        $huruf = is_string($raw1) && trim($raw1) !== '' ? trim($raw1) : null;
                    }

                    if ($angka !== null) {
                        $groupedAngles[$key][] = $angka;
                    }
                    if ($huruf !== null && !isset($groupedLetters[$key])) {
                        $groupedLetters[$key] = $huruf;
                    }
                }

                $scores = [];
                $numericValues = [];
                foreach ($template as $cat) {
                    foreach ($cat['items'] as $item) {
                        $k = $item['key'];
                        $vals = $groupedAngles[$k] ?? [];
                        $avg = count($vals) > 0 ? round(array_sum($vals) / count($vals), 2) : null;
                        $huruf = $avg !== null
                            ? (count($vals) === 1 && isset($groupedLetters[$k]) ? $groupedLetters[$k] : AksiAssessment::scoreToLetter($avg))
                            : ($groupedLetters[$k] ?? null);

                        if ($avg !== null) {
                            $numericValues[] = $avg;
                        }
                        $scores[$k] = [
                            'angka' => $avg,
                            'huruf' => $huruf,
                        ];
                    }
                }

                $count = count($numericValues);
                $jumlah = $count > 0 ? round(array_sum($numericValues), 2) : null;
                $ip = $count > 0 ? round($jumlah / $count, 3) : null;
                $predikat = AksiAssessment::ipToPredikat($ip);

                AksiAssessment::updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'academic_year_id' => $academicYearId,
                        'semester' => $semester,
                    ],
                    [
                        'class_id' => $classId,
                        'scores' => $scores,
                        'jumlah' => $jumlah,
                        'indeks_prestasi' => $ip,
                        'predikat' => $predikat,
                        'updated_by' => $userId,
                        'created_by' => $userId,
                    ]
                );
                $importedCount++;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Berhasil mengimpor nilai AKSI untuk {$importedCount} siswa dari Excel.",
                'data' => [
                    'imported_count' => $importedCount,
                    'matched_competencies' => count($rowKeyMap),
                ],
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengimpor Excel AKSI: ' . $e->getMessage(),
            ], 500);
        }
    }

    private static function normalizeLabel(string $text): string
    {
        $clean = preg_replace('/^[a-z]\.\s*/iu', '', trim($text));
        $clean = str_replace(["\xc2\xa0", "'", "’", "-", "_", " ", "/"], '', strtolower($clean));
        return $clean;
    }

    private static function parseScore(mixed $val): ?float
    {
        if ($val === null || $val === '') {
            return null;
        }
        if (is_numeric($val)) {
            return (float) $val;
        }
        $str = str_replace(',', '.', trim((string) $val));
        return is_numeric($str) ? (float) $str : null;
    }

    private static function matchStudent(string $rawHeader, $students): ?Student
    {
        $clean = trim($rawHeader);
        // Jika format "NICKNAME (Full Name)", ekstrak bagian dalam kurung juga
        if (preg_match('/\((.+)\)/', $clean, $m)) {
            $fullTarget = strtolower(trim($m[1]));
            foreach ($students as $st) {
                if (strtolower(trim($st->nama_lengkap)) === $fullTarget) {
                    return $st;
                }
            }
        }

        $needle = strtolower(preg_replace('/\s*\(.*\)/', '', $clean));
        foreach ($students as $st) {
            if (strtolower(trim($st->nama_lengkap)) === $needle) {
                return $st;
            }
            if ($st->nama_panggilan && strtolower(trim($st->nama_panggilan)) === $needle) {
                return $st;
            }
        }
        foreach ($students as $st) {
            $firstWord = strtolower(explode(' ', trim($st->nama_lengkap))[0]);
            if ($firstWord === $needle || str_contains(strtolower($st->nama_lengkap), $needle)) {
                return $st;
            }
        }

        return null;
    }

    private function authorizeAksiAccess(Request $request, int $classId): void
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }
        if ($user->isAdmin() || $user->role === 'pengawas') {
            return;
        }
        if ($user->isTeacher() && $user->teacher) {
            $schoolClass = SchoolClass::findOrFail($classId);
            if ($schoolClass->wali_kelas_id === $user->teacher->id) {
                return;
            }
        }
        abort(403, 'Akses terbatas: Rapor AKSI hanya dapat diakses oleh Wali Kelas yang bersangkutan, Kepala Sekolah, dan Staf Admin.');
    }
}
