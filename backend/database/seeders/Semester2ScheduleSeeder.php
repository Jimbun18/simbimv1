<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimeSlot;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Semester2ScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $academicYear = AcademicYear::where('nama', '2026/2027')->first() ?? AcademicYear::getActive();
        if (!$academicYear) {
            $this->command?->error('Tahun ajaran aktif tidak ditemukan.');
            return;
        }

        $semester = Semester::where('academic_year_id', $academicYear->id)
            ->where('semester', 'genap')
            ->first();

        if (!$semester) {
            $this->command?->error('Semester Genap (Semester 2) tidak ditemukan.');
            return;
        }

        $subjects = Subject::pluck('id', 'kode')->toArray();
        $classes = SchoolClass::whereIn('tingkat', [1, 2, 3, 4, 5, 6])
            ->get()
            ->keyBy('tingkat');

        $days = ['senin', 'selasa', 'rabu', 'kamis', 'jumat'];

        $timeTemplates = [
            '1-2' => [
                1  => ['nama' => 'Program Pagi',            'jenis' => 'istirahat', 'jam_mulai' => '06:30:00', 'jam_selesai' => '07:00:00'],
                2  => ['nama' => 'Iqro / Tahfidz',          'jenis' => 'belajar',   'jam_mulai' => '07:00:00', 'jam_selesai' => '07:45:00'],
                3  => ['nama' => 'Sholat Dhuha',            'jenis' => 'istirahat', 'jam_mulai' => '07:45:00', 'jam_selesai' => '08:10:00'],
                4  => ['nama' => 'Program 5R',              'jenis' => 'istirahat', 'jam_mulai' => '08:10:00', 'jam_selesai' => '08:30:00'],
                5  => ['nama' => 'JP 1',                    'jenis' => 'belajar',   'jam_mulai' => '08:30:00', 'jam_selesai' => '09:05:00'],
                6  => ['nama' => 'JP 2',                    'jenis' => 'belajar',   'jam_mulai' => '09:05:00', 'jam_selesai' => '09:40:00'],
                7  => ['nama' => 'Istirahat / Snack',       'jenis' => 'istirahat', 'jam_mulai' => '09:40:00', 'jam_selesai' => '10:00:00'],
                8  => ['nama' => 'JP 3',                    'jenis' => 'belajar',   'jam_mulai' => '10:00:00', 'jam_selesai' => '10:35:00'],
                9  => ['nama' => 'JP 4',                    'jenis' => 'belajar',   'jam_mulai' => '10:35:00', 'jam_selesai' => '11:10:00'],
                10 => ['nama' => 'JP 5',                    'jenis' => 'belajar',   'jam_mulai' => '11:10:00', 'jam_selesai' => '11:45:00'],
                11 => ['nama' => 'ISHOMA',                  'jenis' => 'istirahat', 'jam_mulai' => '11:45:00', 'jam_selesai' => '12:15:00'],
                12 => ['nama' => 'Student Diary',           'jenis' => 'istirahat', 'jam_mulai' => '12:15:00', 'jam_selesai' => '12:50:00'],
                13 => ['nama' => 'JP 6 (Tema)',             'jenis' => 'belajar',   'jam_mulai' => '12:50:00', 'jam_selesai' => '13:25:00'],
                14 => ['nama' => 'Persiapan Pulang',        'jenis' => 'istirahat', 'jam_mulai' => '13:25:00', 'jam_selesai' => '13:30:00'],
            ],
            '3-4' => [
                1  => ['nama' => 'Program Pagi',            'jenis' => 'istirahat', 'jam_mulai' => '06:30:00', 'jam_selesai' => '07:00:00'],
                2  => ['nama' => 'Tahfidz',                 'jenis' => 'belajar',   'jam_mulai' => '07:00:00', 'jam_selesai' => '07:45:00'],
                3  => ['nama' => 'Sholat Dhuha & Dzikir',   'jenis' => 'istirahat', 'jam_mulai' => '07:45:00', 'jam_selesai' => '08:10:00'],
                4  => ['nama' => 'Program 5R',              'jenis' => 'istirahat', 'jam_mulai' => '08:10:00', 'jam_selesai' => '08:30:00'],
                5  => ['nama' => 'JP 1',                    'jenis' => 'belajar',   'jam_mulai' => '08:30:00', 'jam_selesai' => '09:05:00'],
                6  => ['nama' => 'JP 2',                    'jenis' => 'belajar',   'jam_mulai' => '09:05:00', 'jam_selesai' => '09:40:00'],
                7  => ['nama' => 'Istirahat / Snack',       'jenis' => 'istirahat', 'jam_mulai' => '09:40:00', 'jam_selesai' => '10:00:00'],
                8  => ['nama' => 'JP 3',                    'jenis' => 'belajar',   'jam_mulai' => '10:00:00', 'jam_selesai' => '10:35:00'],
                9  => ['nama' => 'JP 4',                    'jenis' => 'belajar',   'jam_mulai' => '10:35:00', 'jam_selesai' => '11:10:00'],
                10 => ['nama' => 'JP 5',                    'jenis' => 'belajar',   'jam_mulai' => '11:10:00', 'jam_selesai' => '11:45:00'],
                11 => ['nama' => 'ISHOMA',                  'jenis' => 'istirahat', 'jam_mulai' => '11:45:00', 'jam_selesai' => '12:15:00'],
                12 => ['nama' => 'Student Diary',           'jenis' => 'istirahat', 'jam_mulai' => '12:15:00', 'jam_selesai' => '12:50:00'],
                13 => ['nama' => 'JP 6 (Tema)',             'jenis' => 'belajar',   'jam_mulai' => '12:50:00', 'jam_selesai' => '13:25:00'],
                14 => ['nama' => 'Persiapan Pulang',        'jenis' => 'istirahat', 'jam_mulai' => '13:25:00', 'jam_selesai' => '13:30:00'],
                15 => ['nama' => 'Persiapan Madrasah Diniyah',         'jenis' => 'istirahat', 'jam_mulai' => '13:30:00', 'jam_selesai' => '14:00:00'],
                16 => ['nama' => 'Madin',                   'jenis' => 'belajar',   'jam_mulai' => '14:00:00', 'jam_selesai' => '15:30:00'],
            ],
            '5-6' => [
                1  => ['nama' => 'Program Pagi',            'jenis' => 'istirahat', 'jam_mulai' => '06:30:00', 'jam_selesai' => '07:00:00'],
                2  => ['nama' => 'Tahfidz',                 'jenis' => 'belajar',   'jam_mulai' => '07:00:00', 'jam_selesai' => '07:45:00'],
                3  => ['nama' => 'Sholat Dhuha & Dzikir',   'jenis' => 'istirahat', 'jam_mulai' => '07:45:00', 'jam_selesai' => '08:10:00'],
                4  => ['nama' => 'Program 5R',              'jenis' => 'istirahat', 'jam_mulai' => '08:10:00', 'jam_selesai' => '08:30:00'],
                5  => ['nama' => 'JP 1',                    'jenis' => 'belajar',   'jam_mulai' => '08:30:00', 'jam_selesai' => '09:05:00'],
                6  => ['nama' => 'JP 2',                    'jenis' => 'belajar',   'jam_mulai' => '09:05:00', 'jam_selesai' => '09:40:00'],
                7  => ['nama' => 'Istirahat / Snack',       'jenis' => 'istirahat', 'jam_mulai' => '09:40:00', 'jam_selesai' => '10:00:00'],
                8  => ['nama' => 'JP 3',                    'jenis' => 'belajar',   'jam_mulai' => '10:00:00', 'jam_selesai' => '10:35:00'],
                9  => ['nama' => 'JP 4',                    'jenis' => 'belajar',   'jam_mulai' => '10:35:00', 'jam_selesai' => '11:10:00'],
                10 => ['nama' => 'JP 5',                    'jenis' => 'belajar',   'jam_mulai' => '11:10:00', 'jam_selesai' => '11:45:00'],
                11 => ['nama' => 'ISHOMA',                  'jenis' => 'istirahat', 'jam_mulai' => '11:45:00', 'jam_selesai' => '12:15:00'],
                12 => ['nama' => 'Kokurikuler',             'jenis' => 'belajar',   'jam_mulai' => '12:15:00', 'jam_selesai' => '12:50:00'],
                13 => ['nama' => 'Student Diary & Tambahan','jenis' => 'belajar',   'jam_mulai' => '12:50:00', 'jam_selesai' => '13:25:00'],
                14 => ['nama' => 'Persiapan Madrasah Diniyah',         'jenis' => 'istirahat', 'jam_mulai' => '13:25:00', 'jam_selesai' => '14:30:00'],
                15 => ['nama' => 'Madin',                   'jenis' => 'belajar',   'jam_mulai' => '14:30:00', 'jam_selesai' => '16:00:00'],
            ],
        ];

        // Format entry: [subject_kode|null, judul_kegiatan, tipe_kegiatan]
        $k = fn (string $kode, string $judul): array => [$kode, $judul, 'kbm'];
        $p = fn (string $judul): array => [null, $judul, 'pembiasaan'];

        $data = [
            1 => [
                'jenjang' => '1-2',
                'hari' => [
                    'senin' => [
                        1 => $p('Upacara'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA1', 'IPA (Tema 1)'), 6 => $k('TEMA1', 'IPA (Tema 1)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA1', 'Matematika (Tema 1)'), 9 => $k('TEMA1', 'Matematika (Tema 1)'), 10 => $k('TEMA1', 'Matematika (Tema 1)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA1', 'Tema 1'), 14 => $p('Persiapan Pulang'),
                    ],
                    'selasa' => [
                        1 => $p('Calistung'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA5', 'Al-Quran Hadits (Tema 5)'), 6 => $k('TEMA5', 'Al-Quran Hadits (Tema 5)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 9 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 10 => $k('TEMA5', 'Fikih (Tema 5)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA5', 'SKI (Tema 5)'), 14 => $p('Persiapan Pulang'),
                    ],
                    'rabu' => [
                        1 => $p('Calistung'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA4', 'PJOK (Tema 4)'), 6 => $k('TEMA4', 'PJOK (Tema 4)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA4', 'Gardening (Tema 4)'), 9 => $k('TEMA2', 'Bahasa Jawa (Tema 2)'), 10 => $k('TEMA4', 'Ekonomi Jasa (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA4', 'Tema 4'), 14 => $p('Persiapan Pulang'),
                    ],
                    'kamis' => [
                        1 => $p('Calistung'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA3', 'IPS / Sejarah (Tema 3)'), 6 => $k('TEMA3', 'IPS / Sejarah (Tema 3)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA3', 'PMP / Pendidikan Moral Pancasila (Tema 3)'), 9 => $k('TEMA3', 'PMP / Pendidikan Moral Pancasila (Tema 3)'), 10 => $k('TEMA4', 'Crafting (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA3', 'Tema 3'), 14 => $p('Persiapan Pulang'),
                    ],
                    'jumat' => [
                        1 => $p('Calistung'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 6 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 9 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 10 => $k('TEMA2', 'Bahasa Arab (Tema 2)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA2', 'Seni (Tema 2)'), 14 => $p('Persiapan Pulang'),
                    ],
                ],
            ],
            2 => [
                'jenjang' => '1-2',
                'hari' => [
                    'senin' => [
                        1 => $p('Upacara'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30 & 29'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 6 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 9 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 10 => $k('TEMA2', 'Bahasa Arab (Tema 2)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA2', 'Seni (Tema 2)'), 14 => $p('Persiapan Pulang'),
                    ],
                    'selasa' => [
                        1 => $p('Calistung'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30 & 29'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA1', 'IPA (Tema 1)'), 6 => $k('TEMA1', 'IPA (Tema 1)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA1', 'Matematika (Tema 1)'), 9 => $k('TEMA1', 'Matematika (Tema 1)'), 10 => $k('TEMA1', 'Matematika (Tema 1)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA1', 'Tema 1'), 14 => $p('Persiapan Pulang'),
                    ],
                    'rabu' => [
                        1 => $p('Calistung'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30 & 29'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 6 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 9 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 10 => $k('TEMA5', 'Fikih (Tema 5)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA5', 'Tema 5'), 14 => $p('Persiapan Pulang'),
                    ],
                    'kamis' => [
                        1 => $p('Calistung'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30 & 29'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA4', 'PJOK (Tema 4)'), 6 => $k('TEMA4', 'PJOK (Tema 4)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA4', 'Gardening (Tema 4)'), 9 => $k('TEMA2', 'Bahasa Jawa (Tema 2)'), 10 => $k('TEMA4', 'Ekonomi Jasa (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA4', 'Tema 4'), 14 => $p('Persiapan Pulang'),
                    ],
                    'jumat' => [
                        1 => $p('Calistung'), 2 => $k('TAHFIDZ', 'Iqro / Tahfidz Juz 30 & 29'), 3 => $p('Sholat Dhuha di Kelas'), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA3', 'IPS (Tema 3)'), 6 => $k('TEMA3', 'IPS (Tema 3)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA3', 'PMP / Pendidikan Moral Pancasila (Tema 3)'), 9 => $k('TEMA3', 'PMP / Pendidikan Moral Pancasila (Tema 3)'), 10 => $k('TEMA4', 'Crafting (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary'), 13 => $k('TEMA3', 'Tema 3'), 14 => $p('Persiapan Pulang'),
                    ],
                ],
            ],
            3 => [
                'jenjang' => '3-4',
                'hari' => [
                    'senin' => [
                        1 => $p('Upacara'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 29'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA3', 'IPS (Tema 3)'), 6 => $k('TEMA3', 'IPS (Tema 3)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA3', 'PMP / Pendidikan Moral Pancasila (Tema 3)'), 9 => $k('TEMA3', 'PMP / Pendidikan Moral Pancasila (Tema 3)'), 10 => $k('TEMA3', 'PMP / Pendidikan Moral Pancasila (Tema 3)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Public Speaking'), 13 => $k('TEMA4', 'Crafting (Tema 4)'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Quran'),
                    ],
                    'selasa' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 29'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 6 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 9 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 10 => $k('TEMA2', 'Bahasa Arab (Tema 2)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Coaching / Muhasabah'), 13 => $k('TEMA2', 'Seni (Tema 2)'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Quran'),
                    ],
                    'rabu' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 29'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA1', 'IPA (Tema 1)'), 6 => $k('TEMA1', 'IPA (Tema 1)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA1', 'Matematika (Tema 1)'), 9 => $k('TEMA1', 'Matematika (Tema 1)'), 10 => $k('TEMA1', 'Matematika (Tema 1)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Coaching / Muhasabah'), 13 => $k('TEMA1', 'Tema 1'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Quran'),
                    ],
                    'kamis' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 29'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 6 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 9 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 10 => $k('TEMA5', 'Fikih (Tema 5)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Coaching / Muhasabah'), 13 => $k('TEMA5', 'SKI (Tema 5)'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Quran'),
                    ],
                    'jumat' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 29'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA4', 'PJOK (Tema 4)'), 6 => $k('TEMA4', 'PJOK (Tema 4)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA4', 'Gardening (Tema 4)'), 9 => $k('TEMA2', 'Bahasa Jawa (Tema 2)'), 10 => $k('TEMA4', 'Ekonomi Jasa (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Coaching / Muhasabah'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Quran'),
                    ],
                ],
            ],
            4 => [
                'jenjang' => '3-4',
                'hari' => [
                    'senin' => [
                        1 => $p('Upacara'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA4', 'PJOK (Tema 4)'), 6 => $k('TEMA4', 'PJOK (Tema 4)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA4', 'Gardening (Tema 4)'), 9 => $k('TEMA2', 'Bahasa Jawa (Tema 2)'), 10 => $k('TEMA4', 'Ekonomi Jasa (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Motivasi / Leadership'), 13 => $k('TEMA4', 'Tema 4'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Hadits'),
                    ],
                    'selasa' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA3', 'IPS (Tema 3)'), 6 => $k('TEMA3', 'IPS (Tema 3)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA3', 'PMP / Pendidikan Moral Pancasila (Tema 3)'), 9 => $k('TEMA3', 'PMP / Pendidikan Moral Pancasila (Tema 3)'), 10 => $k('TEMA4', 'Crafting (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Public Speaking'), 13 => $k('TEMA3', 'Tema 3'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Hadits'),
                    ],
                    'rabu' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 6 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 9 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 10 => $k('TEMA2', 'Bahasa Arab (Tema 2)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Public Speaking'), 13 => $k('TEMA2', 'Seni (Tema 2)'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Hadits'),
                    ],
                    'kamis' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA1', 'IPA (Tema 1)'), 6 => $k('TEMA1', 'IPA (Tema 1)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA1', 'Matematika (Tema 1)'), 9 => $k('TEMA1', 'Matematika (Tema 1)'), 10 => $k('TEMA1', 'Matematika (Tema 1)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Public Speaking'), 13 => $k('TEMA1', 'Tema 1'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Hadits'),
                    ],
                    'jumat' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 6 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 9 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 10 => $k('TEMA5', 'Fikih (Tema 5)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $p('Student Diary & Public Speaking'), 13 => $k('TEMA5', 'SKI (Tema 5)'), 14 => $p('Persiapan Kepulangan'),
                        15 => $p('Persiapan Madrasah Diniyah'), 16 => $k('TEMA5', 'Madin Hadits'),
                    ],
                ],
            ],
            5 => [
                'jenjang' => '5-6',
                'hari' => [
                    'senin' => [
                        1 => $p('Upacara'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28 & 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 6 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 9 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'), 10 => $k('TEMA5', 'Fikih (Tema 5)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA5', 'Kokurikuler: Praktik Ibadah (Tema 5)'),
                        13 => $k('TEMA5', 'Student Diary & SKI (Tema 5)'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Fikih'),
                    ],
                    'selasa' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28 & 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA4', 'PJOK (Tema 4)'), 6 => $k('TEMA4', 'PJOK (Tema 4)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA4', 'Gardening (Tema 4)'), 9 => $k('TEMA2', 'Bahasa Jawa (Tema 2)'), 10 => $k('TEMA4', 'Ekonomi Jasa (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA3', 'Kokurikuler: Proyek Lingkungan Sosial (Tema 3)'),
                        13 => $k('TEMA3', 'Student Diary & Kokurikuler: Proyek Sosial Pancasila (Tema 3)'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Fikih'),
                    ],
                    'rabu' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28 & 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA3', 'IPS (Tema 3)'), 6 => $k('TEMA3', 'IPS (Tema 3)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA3', 'PMP (Tema 3)'), 9 => $k('TEMA3', 'PMP (Tema 3)'), 10 => $k('TEMA4', 'Crafting (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA1', 'Kokurikuler: Eksperimen Sains/Matematika (Tema 1)'),
                        13 => $p('Student Diary & Coaching / Muhasabah'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Fikih'),
                    ],
                    'kamis' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28 & 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 6 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 9 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 10 => $k('TEMA2', 'Bahasa Arab (Tema 2)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA2', 'Kokurikuler: Kreasi Seni dan Bahasa (Tema 2)'),
                        13 => $k('TEMA2', 'Student Diary & Seni dan Budaya (Tema 2)'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Fikih'),
                    ],
                    'jumat' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 28 & 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA1', 'IPA (Tema 1)'), 6 => $k('TEMA1', 'IPA (Tema 1)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA1', 'Matematika (Tema 1)'), 9 => $k('TEMA1', 'Matematika (Tema 1)'), 10 => $k('TEMA1', 'Matematika (Tema 1)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA4', 'Kokurikuler: Life Skill / Gardening / Crafting (Tema 4)'),
                        13 => $p('Student Diary & Coaching / Muhasabah'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Fikih'),
                    ],
                ],
            ],
            6 => [
                'jenjang' => '5-6',
                'hari' => [
                    'senin' => [
                        1 => $p('Upacara'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA1', 'IPA (Tema 1)'), 6 => $k('TEMA1', 'Matematika (Tema 1)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA1', 'Matematika (Tema 1)'), 9 => $k('TEMA1', 'IPA (Tema 1)'), 10 => $k('TEMA1', 'Matematika (Tema 1)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA1', 'Kokurikuler: Eksperimen Sains/Matematika (Tema 1)'),
                        13 => $p('Penguatan Materi & Matrikulasi'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Akidah Akhlak'),
                    ],
                    'selasa' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA3', 'Pendidikan Pancasila (Tema 3)'), 6 => $k('TEMA3', 'IPS (Tema 3)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA3', 'IPS (Tema 3)'), 9 => $k('TEMA3', 'Pendidikan Pancasila (Tema 3)'), 10 => $k('TEMA3', 'IPS (Tema 3)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA3', 'Kokurikuler: Proyek Lingkungan Sosial (Tema 3)'),
                        13 => $k('TEMA3', 'Penguatan Materi & Kokurikuler: Proyek Sosial Pancasila (Tema 3)'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Akidah Akhlak'),
                    ],
                    'rabu' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA2', 'Bahasa Inggris (Tema 2)'), 6 => $k('TEMA2', 'Seni dan Budaya (Tema 2)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA2', 'Bahasa Jawa (Tema 2)'), 10 => $k('TEMA2', 'Bahasa Indonesia (Tema 2)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA2', 'Kokurikuler: Kreasi Seni dan Bahasa (Tema 2)'),
                        13 => $p('Penguatan Materi & Matrikulasi'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Akidah Akhlak'),
                    ],
                    'kamis' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA4', 'Gardening (Tema 4)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA4', 'Crafting (Tema 4)'), 9 => $k('TEMA4', 'PJOK (Tema 4)'), 10 => $k('TEMA4', 'Life Skill (Tema 4)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA4', 'Kokurikuler: Life Skill / Gardening / Crafting (Tema 4)'),
                        13 => $k('TEMA4', 'Penguatan Materi & PJOK (Tema 4)'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Akidah Akhlak'),
                    ],
                    'jumat' => [
                        1 => $p('Matrikulasi'), 2 => $k('TAHFIDZ', 'Tahfidz Juz 27'), 3 => $p("Sholat Dhuha, Asma'ul Husna & Dzikir"), 4 => $p('Program 5R Area Kelas / Persiapan Belajar'),
                        5 => $k('TEMA5', 'Fikih (Tema 5)'), 6 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 7 => $p('Istirahat / Snack Time'),
                        8 => $k('TEMA5', 'SKI (Tema 5)'), 9 => $k('TEMA5', 'Quran Hadits (Tema 5)'), 10 => $k('TEMA5', 'Akidah Akhlak (Tema 5)'),
                        11 => $p('Istirahat, Sholat, Makan'), 12 => $k('TEMA5', 'Kokurikuler: Praktik Ibadah (Tema 5)'),
                        13 => $p('Penguatan Materi & Matrikulasi'), 14 => $p('Persiapan Madrasah Diniyah'), 15 => $k('TEMA5', 'Madin Akidah Akhlak'),
                    ],
                ],
            ],
        ];

        DB::transaction(function () use ($academicYear, $semester, $subjects, $classes, $days, $timeTemplates, $data) {
            $slotMap = [];

            foreach ($timeTemplates as $jenjang => $slots) {
                foreach ($days as $hari) {
                    foreach ($slots as $urutan => $meta) {
                        $slot = TimeSlot::updateOrCreate(
                            [
                                'semester_id' => $semester->id,
                                'jenjang' => $jenjang,
                                'hari' => $hari,
                                'urutan' => $urutan,
                            ],
                            [
                                'nama' => $meta['nama'],
                                'jenis' => $meta['jenis'],
                                'jam_mulai' => $meta['jam_mulai'],
                                'jam_selesai' => $meta['jam_selesai'],
                            ]
                        );
                        $slotMap[$jenjang][$hari][$urutan] = $slot->id;
                    }
                }
            }

            $totalSchedules = 0;

            foreach ($data as $tingkat => $config) {
                $schoolClass = $classes->get($tingkat);
                if (!$schoolClass) {
                    $this->command?->warn("Kelas tingkat {$tingkat} tidak ditemukan, dilewati.");
                    continue;
                }

                $jenjang = $config['jenjang'];
                foreach ($config['hari'] as $hari => $entries) {
                    foreach ($entries as $urutan => [$subjectKode, $judul, $tipe]) {
                        $timeSlotId = $slotMap[$jenjang][$hari][$urutan] ?? null;
                        if (!$timeSlotId) {
                            continue;
                        }

                        Schedule::updateOrCreate(
                            [
                                'academic_year_id' => $academicYear->id,
                                'semester_id' => $semester->id,
                                'class_id' => $schoolClass->id,
                                'hari' => $hari,
                                'time_slot_id' => $timeSlotId,
                            ],
                            [
                                'subject_id' => $subjectKode ? ($subjects[$subjectKode] ?? null) : null,
                                'teacher_id' => null,
                                'room_id' => null,
                                'judul_kegiatan' => $judul,
                                'tipe_kegiatan' => $tipe,
                                'catatan' => 'Import jadwal Semester 2 (Tahfidz 07:00-07:45, ISHOMA 11:45-12:15)',
                                'status' => 'aktif',
                            ]
                        );
                        $totalSchedules++;
                    }
                }
            }

            $this->command?->info("Berhasil seed {$totalSchedules} jadwal Semester 2 ({$semester->nama_lengkap}).");
        });
    }
}
