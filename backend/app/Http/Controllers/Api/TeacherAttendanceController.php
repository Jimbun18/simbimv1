<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\SchoolProfile;
use App\Models\Setting;
use App\Models\Staff;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Services\ActivityLogService;
use App\Services\Export\AttendanceRecapExportService;
use App\Services\GeofenceService;
use App\Services\PhotoCompressionService;
use App\Services\TeacherAttendanceService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeacherAttendanceController extends Controller
{
    public function __construct(
        protected GeofenceService $geofenceService,
        protected PhotoCompressionService $photoService
    ) {}

    public function today(Request $request): JsonResponse
    {
        $user = $request->user();
        $teacher = $user->teacher;
        $staff = $user->staff;

        if (!$teacher && !$staff && !$user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak terhubung dengan data Guru atau Tendik.',
                'data' => null,
            ], 403);
        }

        $today = now()->toDateString();
        $holiday = \App\Models\SchoolCalendar::checkHoliday($today);
        $attendance = null;

        if ($teacher || $staff) {
            $attendance = TeacherAttendance::whereDate('tanggal', $today)
                ->when($teacher, fn($q) => $q->where('teacher_id', $teacher->id))
                ->when(!$teacher && $staff, fn($q) => $q->where('staff_id', $staff->id))
                ->first();
        }

        $profile = SchoolProfile::first();
        $geofenceEnabled = (bool) Setting::get('geofence_enabled', true);
        $requirePhoto = (bool) Setting::get('require_selfie_teacher', true);

        return response()->json([
            'success' => true,
            'message' => 'Status presensi hari ini berhasil diambil.',
            'data' => [
                'tanggal' => $today,
                'hari' => now()->locale('id')->isoFormat('dddd'),
                'attendance' => $attendance,
                'has_checked_in' => $attendance !== null && $attendance->jam_masuk !== null,
                'has_checked_out' => $attendance !== null && $attendance->jam_keluar !== null,
                'holiday' => [
                    'is_holiday' => $holiday['is_holiday'],
                    'is_sunday' => $holiday['is_sunday'],
                    'name' => $holiday['name'],
                    'type' => $holiday['type'],
                ],
                'school_config' => [
                    'latitude' => $profile?->latitude,
                    'longitude' => $profile?->longitude,
                    'radius_geofence_m' => $profile?->radius_geofence_m ?? 100,
                    'jam_masuk_default' => $profile?->jam_masuk_default ?? '07:00:00',
                    'jam_pulang_default' => $profile?->jam_pulang_default ?? '15:00:00',
                    'toleransi_terlambat_menit' => $profile?->toleransi_terlambat_menit ?? 15,
                    'geofence_enabled' => $geofenceEnabled,
                    'require_selfie' => $requirePhoto,
                ],
            ],
        ]);
    }

    public function checkIn(Request $request): JsonResponse
    {
        $user = $request->user();
        $teacher = $user->teacher;
        $staff = $user->staff;

        if (!$teacher && !$staff) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak terdaftar sebagai Guru maupun Tenaga Kependidikan.',
                'data' => null,
            ], 403);
        }

        $today = now()->toDateString();

        // Validasi: Apakah hari ini adalah hari libur kalender atau hari Minggu?
        $holiday = \App\Models\SchoolCalendar::checkHoliday($today);
        if ($holiday['is_holiday']) {
            return response()->json([
                'success' => false,
                'message' => "Presensi mandiri guru ditutup. Hari ini adalah {$holiday['name']}.",
                'data' => [
                    'is_holiday' => true,
                    'holiday_name' => $holiday['name'],
                ],
            ], 422);
        }

        $requirePhoto = (bool) Setting::get('require_selfie_teacher', true);

        $rules = [
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];

        if ($requirePhoto) {
            $rules['foto'] = ['required', 'file', 'mimes:jpeg,jpg,png,webp', 'max:5120'];
        } else {
            $rules['foto'] = ['nullable', 'file', 'mimes:jpeg,jpg,png,webp', 'max:5120'];
        }

        $validated = $request->validate($rules);

        $today = now()->toDateString();
        $attendanceQuery = TeacherAttendance::whereDate('tanggal', $today);
        if ($teacher) {
            $attendanceQuery->where('teacher_id', $teacher->id);
        } else {
            $attendanceQuery->where('staff_id', $staff->id);
        }

        $attendance = $attendanceQuery->first();
        if ($attendance && $attendance->jam_masuk) {
            return response()->json([
                'success' => false,
                'message' => "Anda sudah melakukan absen masuk hari ini pukul " . substr($attendance->jam_masuk, 0, 5) . " WIB.",
                'data' => $attendance,
            ], 422);
        }

        // Validasi Geofence
        $geofence = $this->geofenceService->validateLocation(
            $validated['lat'] ?? null,
            $validated['lng'] ?? null
        );

        if (!$geofence['is_valid']) {
            return response()->json([
                'success' => false,
                'message' => $geofence['message'],
                'data' => [
                    'distance_m' => $geofence['distance_m'],
                    'radius_m' => $geofence['radius_m'],
                ],
            ], 422);
        }

        // Upload & kompres foto selfie jika ada
        $photoPath = null;
        if ($request->hasFile('foto')) {
            $stamp = 'SIM-BIM | ' . ($teacher?->nama_lengkap ?? $staff?->nama_lengkap) . ' | ' . now()->format('d/m/Y H:i:s') . ' WIB';
            $photoPath = $this->photoService->compressAndStore(
                $request->file('foto'),
                'attendance/teachers',
                $stamp
            );
        }

        // Hitung Keterlambatan
        $profile = SchoolProfile::first();
        $jamMasukDefault = $profile?->jam_masuk_default ?? '07:00:00';
        $toleransi = (int) ($profile?->toleransi_terlambat_menit ?? 15);
        $waktuMasuk = now();
        $targetJam = Carbon::parse($waktuMasuk->toDateString() . ' ' . $jamMasukDefault, $waktuMasuk->timezone);
        $batasToleransi = $targetJam->copy()->addMinutes($toleransi);

        $isTerlambat = $waktuMasuk->greaterThan($batasToleransi);
        $menitTerlambat = 0;
        if ($isTerlambat) {
            $menitTerlambat = (int) max(1, $targetJam->diffInMinutes($waktuMasuk));
        }

        $serverTime = $waktuMasuk->toTimeString();

        $data = [
            'teacher_id' => $teacher?->id,
            'staff_id' => $teacher ? null : $staff?->id,
            'tanggal' => $today,
            'jam_masuk' => $serverTime,
            'status' => $isTerlambat ? 'terlambat' : 'hadir',
            'lat' => $validated['lat'] ?? null,
            'lng' => $validated['lng'] ?? null,
            'jarak_masuk_m' => $geofence['distance_m'] ?? null,
            'foto_masuk' => $photoPath,
            'is_terlambat' => $isTerlambat,
            'menit_keterlambatan' => $menitTerlambat,
            'keterangan' => $validated['keterangan'] ?? ($isTerlambat ? "Terlambat {$menitTerlambat} menit" : null),
            'status_persetujuan' => 'disetujui',
            'created_by' => $user->id,
        ];

        if ($attendance) {
            $attendance->update($data);
            $record = $attendance;
        } else {
            $record = TeacherAttendance::create($data);
        }

        ActivityLogService::log(
            aksi: 'check_in',
            modul: 'teacher_attendance',
            targetType: TeacherAttendance::class,
            targetId: $record->id,
            dataSesudah: $record->toArray(),
            keterangan: "Absen masuk berhasil: " . ($teacher?->nama_lengkap ?? $staff?->nama_lengkap) . " pukul {$serverTime} WIB." . ($isTerlambat ? " (Terlambat {$menitTerlambat} menit)" : "")
        );

        return response()->json([
            'success' => true,
            'message' => $isTerlambat
                ? "Absen masuk berhasil tercatat. Anda terlambat {$menitTerlambat} menit."
                : 'Absen masuk berhasil. Selamat mengajar dan beraktivitas!',
            'data' => $record,
        ], 200);
    }

    public function checkOut(Request $request): JsonResponse
    {
        $user = $request->user();
        $teacher = $user->teacher;
        $staff = $user->staff;

        if (!$teacher && !$staff) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak terdaftar sebagai Guru maupun Tenaga Kependidikan.',
                'data' => null,
            ], 403);
        }

        $requirePhoto = (bool) Setting::get('require_selfie_teacher', true);

        $rules = [
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'foto' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ];

        $validated = $request->validate($rules);

        $today = now()->toDateString();
        $attendance = TeacherAttendance::whereDate('tanggal', $today)
            ->when($teacher, fn($q) => $q->where('teacher_id', $teacher->id))
            ->when(!$teacher && $staff, fn($q) => $q->where('staff_id', $staff->id))
            ->first();

        if (!$attendance || !$attendance->jam_masuk) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum melakukan absen masuk hari ini. Silakan absen masuk terlebih dahulu.',
                'data' => null,
            ], 422);
        }

        if ($attendance->jam_keluar) {
            return response()->json([
                'success' => false,
                'message' => "Anda sudah melakukan absen pulang hari ini pukul " . substr($attendance->jam_keluar, 0, 5) . " WIB.",
                'data' => $attendance,
            ], 422);
        }

        // Validasi Geofence
        $geofence = $this->geofenceService->validateLocation(
            $validated['lat'] ?? null,
            $validated['lng'] ?? null
        );

        if (!$geofence['is_valid']) {
            return response()->json([
                'success' => false,
                'message' => $geofence['message'],
                'data' => [
                    'distance_m' => $geofence['distance_m'],
                    'radius_m' => $geofence['radius_m'],
                ],
            ], 422);
        }

        $photoPath = null;
        if ($request->hasFile('foto')) {
            $stamp = 'SIM-BIM | ' . ($teacher?->nama_lengkap ?? $staff?->nama_lengkap) . ' | PULANG | ' . now()->format('d/m/Y H:i:s') . ' WIB';
            $photoPath = $this->photoService->compressAndStore(
                $request->file('foto'),
                'attendance/teachers',
                $stamp
            );
        }

        $profile = SchoolProfile::first();
        $jamPulangDefault = $profile?->jam_pulang_default ?? '14:30:00';
        $waktuKeluar = now();
        $targetJamPulang = Carbon::parse($waktuKeluar->toDateString() . ' ' . $jamPulangDefault, $waktuKeluar->timezone);
        $isPulangAwal = $waktuKeluar->lessThan($targetJamPulang);
        $menitPulangAwal = 0;
        if ($isPulangAwal) {
            $menitPulangAwal = (int) max(1, $waktuKeluar->diffInMinutes($targetJamPulang));
        }

        $serverTime = $waktuKeluar->toTimeString();

        // Keterangan catatan pulang awal jika ada
        $keteranganPulang = $attendance->keterangan;
        if ($isPulangAwal) {
            $catatanPulangAwal = "Pulang awal {$menitPulangAwal} menit";
            $keteranganPulang = $keteranganPulang ? "{$keteranganPulang} | {$catatanPulangAwal}" : $catatanPulangAwal;
        }

        $attendance->update([
            'jam_keluar' => $serverTime,
            'lat_keluar' => $validated['lat'] ?? null,
            'lng_keluar' => $validated['lng'] ?? null,
            'jarak_keluar_m' => $geofence['distance_m'] ?? null,
            'foto_pulang' => $photoPath,
            'keterangan' => $keteranganPulang,
            'updated_by' => $user->id,
        ]);

        ActivityLogService::log(
            aksi: 'check_out',
            modul: 'teacher_attendance',
            targetType: TeacherAttendance::class,
            targetId: $attendance->id,
            dataSesudah: $attendance->toArray(),
            keterangan: "Absen pulang berhasil: " . ($teacher?->nama_lengkap ?? $staff?->nama_lengkap) . " pukul {$serverTime} WIB." . ($isPulangAwal ? " (Pulang awal {$menitPulangAwal} menit)" : "")
        );

        $msg = $isPulangAwal
            ? "Absen pulang berhasil tercatat. Anda pulang {$menitPulangAwal} menit lebih awal dari jam kerja standar ({$jamPulangDefault})."
            : 'Absen pulang berhasil tercatat. Terima kasih atas dedikasi Anda hari ini!';

        return response()->json([
            'success' => true,
            'message' => $msg,
            'data' => $attendance,
        ]);
    }

    public function leave(Request $request): JsonResponse
    {
        $user = $request->user();
        $teacher = $user->teacher;
        $staff = $user->staff;

        if (!$teacher && !$staff) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak terdaftar sebagai Guru maupun Tenaga Kependidikan.',
                'data' => null,
            ], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:izin,sakit,dinas'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'keterangan' => ['required', 'string', 'max:500'],
            'lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $lampiranPath = null;
        if ($request->hasFile('lampiran')) {
            $lampiranPath = $request->file('lampiran')->store('attendance/leaves', 'public');
        }

        $start = Carbon::parse($validated['tanggal_mulai']);
        $end = Carbon::parse($validated['tanggal_selesai']);

        $createdRecords = [];

        DB::transaction(function () use ($start, $end, $teacher, $staff, $validated, $lampiranPath, $user, &$createdRecords) {
            $current = $start->copy();
            while ($current->lte($end)) {
                // Jangan buat pada hari Minggu
                if ($current->dayOfWeek !== Carbon::SUNDAY) {
                    $dateStr = $current->toDateString();
                    $record = TeacherAttendance::updateOrCreate(
                        [
                            'teacher_id' => $teacher?->id,
                            'staff_id' => $teacher ? null : $staff?->id,
                            'tanggal' => $dateStr,
                        ],
                        [
                            'status' => $validated['status'],
                            'keterangan' => $validated['keterangan'],
                            'surat_izin_path' => $lampiranPath,
                            'status_persetujuan' => 'diajukan',
                            'created_by' => $user->id,
                        ]
                    );
                    $createdRecords[] = $record;
                }
                $current->addDay();
            }
        });

        ActivityLogService::log(
            aksi: 'request_leave',
            modul: 'teacher_attendance',
            targetType: TeacherAttendance::class,
            targetId: $createdRecords[0]->id ?? null,
            keterangan: "Pengajuan {$validated['status']} oleh " . ($teacher?->nama_lengkap ?? $staff?->nama_lengkap) . " dari {$validated['tanggal_mulai']} s.d {$validated['tanggal_selesai']}."
        );

        // Notifikasi ke Kepala Sekolah & Staf Admin
        $pemohonName = $teacher?->nama_lengkap ?? $staff?->nama_lengkap ?? $user->nama;
        NotificationService::notifyAdmins(
            title: "Pengajuan {$validated['status']}: {$pemohonName}",
            message: "Ustadz/ah {$pemohonName} mengajukan permohonan {$validated['status']} dari {$validated['tanggal_mulai']} s.d {$validated['tanggal_selesai']}.",
            type: 'warning',
            targetUrl: '/attendance-management?tab=teachers'
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan izin/sakit berhasil dikirim dan menunggu persetujuan Kepala Sekolah.',
            'data' => $createdRecords,
        ], 201);
    }

    public function approveLeave(Request $request, int $id): JsonResponse
    {
        $attendance = TeacherAttendance::findOrFail($id);

        // Dukung alias status_approval maupun status_persetujuan
        if (!$request->has('status_persetujuan') && $request->has('status_approval')) {
            $request->merge(['status_persetujuan' => $request->input('status_approval')]);
        }

        $validated = $request->validate([
            'status_persetujuan' => ['required', 'in:disetujui,ditolak'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ]);

        $alasan = $validated['alasan'] ?? $request->input('alasan');

        $oldData = $attendance->toArray();

        $keteranganBaru = $attendance->keterangan;
        if (!empty($alasan)) {
            $keteranganBaru = $attendance->keterangan 
                ? ($attendance->keterangan . " | Catatan persetujuan: " . $alasan) 
                : $alasan;
        }

        $attendance->update([
            'status_persetujuan' => $validated['status_persetujuan'],
            'disetujui_oleh' => $request->user()->id,
            'keterangan' => $keteranganBaru,
            'updated_by' => $request->user()->id,
        ]);

        ActivityLogService::log(
            aksi: 'approve_leave',
            modul: 'teacher_attendance',
            targetType: TeacherAttendance::class,
            targetId: $attendance->id,
            dataSebelum: $oldData,
            dataSesudah: $attendance->fresh()->toArray(),
            keterangan: "Kepala Sekolah {$validated['status_persetujuan']} permohonan {$attendance->status} ID #{$attendance->id}."
        );

        // Notifikasi ke Guru Pemohon (In-App Dashboard + Email via teachers.email)
        if ($attendance->teacher_id) {
            $statusText = $validated['status_persetujuan'] === 'disetujui' ? 'DISETUJUI' : 'DITOLAK';
            $tglStr = $attendance->tanggal instanceof Carbon ? $attendance->tanggal->format('d/m/Y') : Carbon::parse($attendance->tanggal)->format('d/m/Y');
            try {
                NotificationService::notifyTeacher(
                    teacher: $attendance->teacher_id,
                    title: "Pengajuan Izin {$statusText}",
                    message: "Permohonan izin Anda untuk tanggal {$tglStr} telah {$statusText} oleh Kepala Sekolah." . (!empty($alasan) ? " Catatan: {$alasan}" : ""),
                    type: $validated['status_persetujuan'] === 'disetujui' ? 'success' : 'danger',
                    targetUrl: '/my-attendance-history',
                    sendEmail: true,
                    extraDetails: [
                        'Tanggal Izin' => $tglStr,
                        'Jenis Permohonan' => strtoupper($attendance->status),
                        'Keputusan' => $statusText,
                        'Catatan Pimpinan' => !empty($alasan) ? $alasan : 'Tidak ada catatan khusus',
                    ]
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Gagal kirim notifikasi izin ke guru ID {$attendance->teacher_id}: " . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Permohonan berhasil di-{$validated['status_persetujuan']}.",
            'data' => $attendance,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();

        if ($isAdmin) {
            $syncDate = $request->query('tanggal', now()->toDateString());
            TeacherAttendanceService::syncAutoAlpha($syncDate);
        }

        $query = TeacherAttendance::with(['teacher:id,nip,nik,nama_lengkap,jenis_ptk,foto_path', 'staff:id,nik,nama_lengkap,jabatan,foto_path']);

        // Jika bukan admin atau meminta riwayat personal, hanya bisa melihat absensinya sendiri
        if (!$isAdmin || $request->boolean('personal')) {
            $teacher = $user->teacher;
            $staff = $user->staff;
            if ($teacher) {
                $query->where('teacher_id', $teacher->id);
            } elseif ($staff) {
                $query->where('staff_id', $staff->id);
            } else {
                return response()->json(['success' => true, 'data' => [], 'summary' => []]);
            }
        } else {
            if ($request->filled('teacher_id')) {
                $query->where('teacher_id', $request->query('teacher_id'));
            }
            if ($request->filled('staff_id')) {
                $query->where('staff_id', $request->query('staff_id'));
            }
        }

        if ($request->filled('tanggal')) {
            $query->whereDate('tanggal', $request->query('tanggal'));
        }

        if ($request->filled('bulan') && $request->filled('tahun')) {
            $query->whereYear('tanggal', $request->query('tahun'))
                ->whereMonth('tanggal', $request->query('bulan'));
        } elseif ($request->filled('bulan')) {
            $query->whereMonth('tanggal', $request->query('bulan'));
        } elseif ($request->filled('tahun')) {
            $query->whereYear('tanggal', $request->query('tahun'));
        }

        if ($request->filled('status') && $request->query('status') !== 'belum_absen') {
            $query->where('status', $request->query('status'));
        }

        if ($request->has('is_terlambat')) {
            $query->where('is_terlambat', filter_var($request->query('is_terlambat'), FILTER_VALIDATE_BOOLEAN));
        }

        // Summary stats
        $summaryQuery = clone $query;
        $allRecords = $summaryQuery->get();

        $teacherUserIds = \App\Models\Teacher::pluck('user_id')->filter()->unique();
        $totalTeachers = \App\Models\Teacher::count();
        $totalStaff = \App\Models\Staff::whereNotIn('user_id', $teacherUserIds)->count();
        $totalPtk = $totalTeachers + $totalStaff;

        $totalRecord = $allRecords->count();
        $hadir = $allRecords->where('status', 'hadir')->count();
        $terlambat = $allRecords->filter(function ($rec) {
            return $rec->status === 'terlambat' || $rec->is_terlambat;
        })->count();
        $hadirTepatWaktu = $allRecords->where('status', 'hadir')->where('is_terlambat', false)->count();
        $izin = $allRecords->where('status', 'izin')->count();
        $sakit = $allRecords->where('status', 'sakit')->count();
        $dinas = $allRecords->where('status', 'dinas')->count();
        $alpa = $allRecords->where('status', 'alpa')->count();

        $totalHadirFisik = $hadir + $terlambat + $dinas;

        $persentaseKehadiran = $totalPtk > 0 
            ? round(($totalHadirFisik / $totalPtk) * 100, 1) 
            : ($totalRecord > 0 ? round(($totalHadirFisik / $totalRecord) * 100, 1) : 0);

        $kepatuhanRate = $totalPtk > 0 
            ? round(($totalRecord / $totalPtk) * 100, 1) 
            : ($totalRecord > 0 ? 100 : 0);

        $belumAbsen = max(0, $totalPtk - $totalRecord);

        $summary = [
            'total_record' => $totalRecord,
            'total_ptk' => $totalPtk,
            'total_teachers' => $totalTeachers,
            'total_staff' => $totalStaff,
            'hadir' => $hadir,
            'hadir_tepat_waktu' => $hadirTepatWaktu,
            'terlambat' => $terlambat,
            'izin' => $izin,
            'sakit' => $sakit,
            'dinas' => $dinas,
            'alpa' => $alpa,
            'belum_absen' => $belumAbsen,
            'total_hadir_fisik' => $totalHadirFisik,
            'persentase_kehadiran' => $persentaseKehadiran,
            'kepatuhan_rate' => $kepatuhanRate,
        ];

        // Mode Monitoring Seluruh PTK (Pendidik & Tendik yang sudah maupun belum check-in)
        if ($request->boolean('with_all_ptk') && $isAdmin && $request->filled('tanggal')) {
            $tanggal = $request->query('tanggal');
            $teachers = \App\Models\Teacher::select('id', 'nip', 'nik', 'nama_lengkap', 'jenis_ptk', 'foto_path', 'user_id')->get();
            $teacherUserIds = $teachers->pluck('user_id')->filter()->unique();
            $teacherNiks = $teachers->pluck('nik')->filter()->unique();

            // Hanya ambil staf yang BELUM terdaftar sebagai Teacher agar tidak terjadi double PTK
            $staffs = \App\Models\Staff::select('id', 'nik', 'nama_lengkap', 'jabatan', 'foto_path', 'user_id')
                ->whereNotIn('user_id', $teacherUserIds)
                ->whereNotIn('nik', $teacherNiks)
                ->get();

            $existingAttendances = TeacherAttendance::with(['teacher:id,nip,nik,nama_lengkap,jenis_ptk,foto_path', 'staff:id,nik,nama_lengkap,jabatan,foto_path'])
                ->whereDate('tanggal', $tanggal)
                ->get();

            $teacherAttendanceMap = $existingAttendances->whereNotNull('teacher_id')->keyBy('teacher_id');
            $staffAttendanceMap = $existingAttendances->whereNotNull('staff_id')->keyBy('staff_id');

            $allPtkList = collect();

            foreach ($teachers as $t) {
                if ($teacherAttendanceMap->has($t->id)) {
                    $att = $teacherAttendanceMap->get($t->id);
                    $att->ptk_type = 'guru';
                    $allPtkList->push($att);
                } else {
                    $allPtkList->push([
                        'id' => null,
                        'teacher_id' => $t->id,
                        'staff_id' => null,
                        'tanggal' => $tanggal,
                        'jam_masuk' => null,
                        'jam_keluar' => null,
                        'status' => 'belum_absen',
                        'lat' => null,
                        'lng' => null,
                        'jarak_masuk_m' => null,
                        'foto_masuk' => null,
                        'is_terlambat' => false,
                        'menit_keterlambatan' => 0,
                        'keterangan' => 'Belum melakukan check-in GPS',
                        'status_persetujuan' => 'disetujui',
                        'teacher' => $t,
                        'staff' => null,
                        'ptk_type' => 'guru',
                    ]);
                }
            }

            foreach ($staffs as $s) {
                if ($staffAttendanceMap->has($s->id)) {
                    $att = $staffAttendanceMap->get($s->id);
                    $att->ptk_type = 'tendik';
                    $allPtkList->push($att);
                } else {
                    $allPtkList->push([
                        'id' => null,
                        'teacher_id' => null,
                        'staff_id' => $s->id,
                        'tanggal' => $tanggal,
                        'jam_masuk' => null,
                        'jam_keluar' => null,
                        'status' => 'belum_absen',
                        'lat' => null,
                        'lng' => null,
                        'jarak_masuk_m' => null,
                        'foto_masuk' => null,
                        'is_terlambat' => false,
                        'menit_keterlambatan' => 0,
                        'keterangan' => 'Belum melakukan check-in GPS',
                        'status_persetujuan' => 'disetujui',
                        'teacher' => null,
                        'staff' => $s,
                        'ptk_type' => 'tendik',
                    ]);
                }
            }

            // Filter status jika ada
            if ($request->filled('status')) {
                $statusFilter = $request->query('status');
                $allPtkList = $allPtkList->filter(function ($item) use ($statusFilter) {
                    $st = is_array($item) ? ($item['status'] ?? '') : ($item->status ?? '');
                    if ($statusFilter === 'terlambat') {
                        $isTerlambat = is_array($item) ? ($item['is_terlambat'] ?? false) : ($item->is_terlambat ?? false);
                        return $st === 'terlambat' || $isTerlambat;
                    }
                    return $st === $statusFilter;
                });
            }

            // Filter kategori guru/tendik jika ada
            if ($request->filled('kategori')) {
                $kat = $request->query('kategori');
                $allPtkList = $allPtkList->filter(function ($item) use ($kat) {
                    $ptkType = is_array($item) ? ($item['ptk_type'] ?? '') : ($item->ptk_type ?? '');
                    return $ptkType === $kat;
                });
            }

            // Filter pencarian nama/NIP jika ada
            if ($request->filled('search')) {
                $q = strtolower($request->query('search'));
                $allPtkList = $allPtkList->filter(function ($item) use ($q) {
                    $teacher = is_array($item) ? ($item['teacher'] ?? null) : ($item->teacher ?? null);
                    $staff = is_array($item) ? ($item['staff'] ?? null) : ($item->staff ?? null);
                    $nama = strtolower($teacher?->nama_lengkap ?? $staff?->nama_lengkap ?? '');
                    $nip = strtolower($teacher?->nip ?? $staff?->nik ?? '');
                    return str_contains($nama, $q) || str_contains($nip, $q);
                });
            }

            $allPtkList = $allPtkList->values();

            return response()->json([
                'success' => true,
                'message' => 'Data monitoring presensi guru & tendik berhasil diambil.',
                'data' => $allPtkList,
                'summary' => $summary,
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $allPtkList->count(),
                    'total' => $allPtkList->count(),
                ],
            ]);
        }

        $perPage = min((int) $request->query('per_page', 20), 100);
        $attendances = $query->orderBy('tanggal', 'desc')->orderBy('jam_masuk', 'desc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Data rekap absensi guru & tendik berhasil diambil.',
            'data' => $attendances->items(),
            'summary' => $summary,
            'meta' => [
                'current_page' => $attendances->currentPage(),
                'last_page' => $attendances->lastPage(),
                'per_page' => $attendances->perPage(),
                'total' => $attendances->total(),
            ],
        ]);
    }

    public function correct(Request $request, int $id): JsonResponse
    {
        $attendance = TeacherAttendance::findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'in:hadir,izin,sakit,alpa,dinas'],
            'jam_masuk' => ['nullable', 'date_format:H:i:s,H:i'],
            'jam_keluar' => ['nullable', 'date_format:H:i:s,H:i'],
            'is_terlambat' => ['sometimes', 'boolean'],
            'menit_keterlambatan' => ['nullable', 'integer', 'min:0'],
            'alasan_koreksi' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $oldData = $attendance->toArray();

        $validated['updated_by'] = $request->user()->id;
        $attendance->update($validated);

        ActivityLogService::log(
            aksi: 'correct_attendance',
            modul: 'teacher_attendance',
            targetType: TeacherAttendance::class,
            targetId: $attendance->id,
            dataSebelum: $oldData,
            dataSesudah: $attendance->fresh()->toArray(),
            keterangan: "Admin mengoreksi absensi ID #{$attendance->id}. Alasan: {$validated['alasan_koreksi']}."
        );

        return response()->json([
            'success' => true,
            'message' => 'Absensi berhasil dikoreksi oleh Admin.',
            'data' => $attendance->fresh(),
        ]);
    }

    public function adminBackup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ptk_type' => ['required', 'in:guru,tendik'],
            'ptk_id' => ['required', 'integer'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['required', 'in:hadir,terlambat,dinas,izin,sakit,alpa'],
            'jam_masuk' => ['nullable', 'date_format:H:i:s,H:i'],
            'jam_keluar' => ['nullable', 'date_format:H:i:s,H:i'],
            'kategori_alasan' => ['required', 'in:trouble_perangkat,kedinasan,lupa_izin,koreksi_admin'],
            'alasan_koreksi' => ['required', 'string', 'min:10', 'max:500'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $person = $validated['ptk_type'] === 'guru'
            ? Teacher::findOrFail($validated['ptk_id'])
            : Staff::findOrFail($validated['ptk_id']);

        $startDate = Carbon::parse($validated['start_date'])->toDateString();
        $endDate = Carbon::parse($validated['end_date'] ?? $startDate)->toDateString();
        if (Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) > 31) {
            return response()->json([
                'success' => false,
                'message' => 'Rentang tanggal backup maksimal 31 hari dalam satu proses.',
            ], 422);
        }

        $kategoriLabels = [
            'trouble_perangkat' => 'Trouble Perangkat',
            'kedinasan' => 'Kedinasan Luar',
            'lupa_izin' => 'Lupa Izin / Sakit',
            'koreksi_admin' => 'Koreksi Administratif',
        ];
        $katLabel = $kategoriLabels[$validated['kategori_alasan']] ?? 'Backup Admin';
        $fullAlasan = "[{$katLabel}] {$validated['alasan_koreksi']}";

        $profile = SchoolProfile::first();
        $jamMasukDefault = $profile?->jam_masuk_default ?? '07:00:00';
        $toleransi = (int) ($profile?->toleransi_terlambat_menit ?? 15);

        $normalizeTime = fn (?string $t): ?string => $t ? (strlen($t) === 5 ? $t . ':00' : $t) : null;
        $jamMasuk = $normalizeTime($validated['jam_masuk'] ?? null);
        $jamKeluar = $normalizeTime($validated['jam_keluar'] ?? null);

        $user = $request->user();
        $savedCount = 0;

        DB::transaction(function () use (
            $startDate, $endDate, $validated, $person, $jamMasuk, $jamKeluar,
            $jamMasukDefault, $toleransi, $fullAlasan, $user, &$savedCount
        ) {
            $period = CarbonPeriod::create($startDate, $endDate);
            foreach ($period as $dt) {
                $tgl = $dt->toDateString();

                $query = TeacherAttendance::whereDate('tanggal', $tgl);
                if ($validated['ptk_type'] === 'guru') {
                    $query->where('teacher_id', $person->id);
                } else {
                    $query->where('staff_id', $person->id);
                }
                $existing = $query->first();
                $oldData = $existing?->toArray();

                $isTerlambat = false;
                $menitTerlambat = 0;
                if ($validated['status'] === 'terlambat') {
                    $isTerlambat = true;
                    if ($jamMasuk) {
                        $targetJam = Carbon::parse($tgl . ' ' . $jamMasukDefault);
                        $actualJam = Carbon::parse($tgl . ' ' . $jamMasuk);
                        $menitTerlambat = $actualJam->greaterThan($targetJam)
                            ? (int) max(1, $targetJam->diffInMinutes($actualJam))
                            : 0;
                    }
                } elseif ($validated['status'] === 'hadir' && $jamMasuk) {
                    $targetJam = Carbon::parse($tgl . ' ' . $jamMasukDefault);
                    $batas = $targetJam->copy()->addMinutes($toleransi);
                    $actualJam = Carbon::parse($tgl . ' ' . $jamMasuk);
                    if ($actualJam->greaterThan($batas)) {
                        $isTerlambat = true;
                        $menitTerlambat = (int) max(1, $targetJam->diffInMinutes($actualJam));
                    }
                }

                $payload = [
                    'teacher_id' => $validated['ptk_type'] === 'guru' ? $person->id : null,
                    'staff_id' => $validated['ptk_type'] === 'tendik' ? $person->id : null,
                    'tanggal' => $tgl,
                    'status' => ($validated['status'] === 'hadir' && $isTerlambat) ? 'terlambat' : $validated['status'],
                    'jam_masuk' => in_array($validated['status'], ['hadir', 'terlambat'], true) ? ($jamMasuk ?? $existing?->jam_masuk) : null,
                    'jam_keluar' => in_array($validated['status'], ['hadir', 'terlambat'], true) ? ($jamKeluar ?? $existing?->jam_keluar) : null,
                    'is_terlambat' => $isTerlambat,
                    'menit_keterlambatan' => $menitTerlambat,
                    'status_persetujuan' => 'disetujui',
                    'disetujui_oleh' => $user->id,
                    'alasan_koreksi' => $fullAlasan,
                    'keterangan' => $validated['keterangan'] ?? ($existing?->keterangan ?: $fullAlasan),
                    'created_by' => $existing?->created_by ?? $user->id,
                    'updated_by' => $user->id,
                ];

                if ($existing) {
                    $existing->update($payload);
                    $record = $existing->fresh();
                } else {
                    $record = TeacherAttendance::create($payload);
                }

                ActivityLogService::log(
                    aksi: 'admin_backup_attendance',
                    modul: 'teacher_attendance',
                    targetType: TeacherAttendance::class,
                    targetId: $record->id,
                    dataSebelum: $oldData,
                    dataSesudah: $record->toArray(),
                    keterangan: "Backup/Kontrol Admin untuk {$person->nama_lengkap} ({$tgl}) → {$record->status}. {$fullAlasan}"
                );
                $savedCount++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Backup absensi {$person->nama_lengkap} berhasil disimpan untuk {$savedCount} hari.",
        ]);
    }

    public function getScheduleSettings(): JsonResponse
    {
        $profile = SchoolProfile::first();
        return response()->json([
            'success' => true,
            'data' => [
                'jam_masuk_default' => substr((string) ($profile?->jam_masuk_default ?? '07:00:00'), 0, 5),
                'jam_pulang_default' => substr((string) ($profile?->jam_pulang_default ?? '14:30:00'), 0, 5),
                'toleransi_terlambat_menit' => (int) ($profile?->toleransi_terlambat_menit ?? 15),
                'radius_geofence_m' => (int) ($profile?->radius_geofence_m ?? 100),
            ],
        ]);
    }

    public function updateScheduleSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'jam_masuk_default' => ['required', 'date_format:H:i'],
            'jam_pulang_default' => ['required', 'date_format:H:i'],
            'toleransi_terlambat_menit' => ['required', 'integer', 'min:0', 'max:180'],
            'radius_geofence_m' => ['required', 'integer', 'min:10', 'max:5000'],
            'alasan' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        $profile = SchoolProfile::firstOrFail();
        $oldData = [
            'jam_masuk_default' => $profile->jam_masuk_default,
            'jam_pulang_default' => $profile->jam_pulang_default,
            'toleransi_terlambat_menit' => $profile->toleransi_terlambat_menit,
            'radius_geofence_m' => $profile->radius_geofence_m,
        ];

        $profile->update([
            'jam_masuk_default' => $validated['jam_masuk_default'] . ':00',
            'jam_pulang_default' => $validated['jam_pulang_default'] . ':00',
            'toleransi_terlambat_menit' => (int) $validated['toleransi_terlambat_menit'],
            'radius_geofence_m' => (int) $validated['radius_geofence_m'],
            'updated_by' => $request->user()->id,
        ]);

        $newData = [
            'jam_masuk_default' => $profile->jam_masuk_default,
            'jam_pulang_default' => $profile->jam_pulang_default,
            'toleransi_terlambat_menit' => $profile->toleransi_terlambat_menit,
            'radius_geofence_m' => $profile->radius_geofence_m,
        ];

        ActivityLogService::log(
            aksi: 'update_schedule_settings',
            modul: 'teacher_attendance',
            targetType: SchoolProfile::class,
            targetId: $profile->id,
            dataSebelum: $oldData,
            dataSesudah: $newData,
            keterangan: "Admin mengubah pengaturan jam absensi: masuk {$validated['jam_masuk_default']}, pulang {$validated['jam_pulang_default']}, toleransi {$validated['toleransi_terlambat_menit']} menit. Alasan: {$validated['alasan']}"
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan jam & radius absensi berhasil diperbarui.',
            'data' => $newData,
        ]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $logs = ActivityLog::with('user:id,nama,username')
            ->where('modul', 'teacher_attendance')
            ->whereIn('aksi', ['admin_backup_attendance', 'correct_attendance', 'update_schedule_settings', 'approve_leave'])
            ->latest('created_at')
            ->paginate(min((int) $request->query('per_page', 30), 100));

        return response()->json([
            'success' => true,
            'data' => $logs->items(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    protected function resolveRecapDateRange(Request $request): array
    {
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        if ($request->filled('bulan') && $request->filled('tahun')) {
            $tahun = (int) $request->query('tahun');
            $bulan = (int) $request->query('bulan');
            $startDate = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth()->toDateString();
            $endDate = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth()->toDateString();
        } elseif ($request->filled('bulan')) {
            $bulan = (int) $request->query('bulan');
            $tahun = (int) now()->year;
            $startDate = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth()->toDateString();
            $endDate = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth()->toDateString();
        } elseif ($request->filled('tahun') && empty($startDate) && empty($endDate)) {
            $tahun = (int) $request->query('tahun');
            $startDate = Carbon::createFromDate($tahun, 1, 1)->startOfYear()->toDateString();
            $endDate = Carbon::createFromDate($tahun, 12, 31)->endOfYear()->toDateString();
        }

        if (empty($startDate)) {
            $startDate = now()->startOfMonth()->toDateString();
        }
        if (empty($endDate)) {
            $endDate = now()->toDateString();
        }

        return [$startDate, $endDate];
    }

    public function recap(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Hanya Admin dan Kepala Sekolah yang dapat mengakses rekapitulasi presensi guru & tendik.'], 403);
        }

        [$startDate, $endDate] = $this->resolveRecapDateRange($request);

        $kategori = $request->query('kategori'); // 'guru' | 'tendik' | null
        $search = $request->query('search');

        $recap = $this->buildTeacherRecapData($startDate, $endDate, $kategori, $search);

        return response()->json([
            'success' => true,
            'message' => 'Data rekapitulasi presensi guru & tendik berhasil dimuat.',
            'data' => $recap,
        ]);
    }

    public function exportRecap(Request $request, AttendanceRecapExportService $exportService): StreamedResponse
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            abort(403, 'Akses ditolak.');
        }

        [$startDate, $endDate] = $this->resolveRecapDateRange($request);

        $kategori = $request->query('kategori');
        $search = $request->query('search');

        $recap = $this->buildTeacherRecapData($startDate, $endDate, $kategori, $search);

        return $exportService->exportTeacherRecap($recap, $startDate, $endDate);
    }

    protected function buildPtkRecapRow(object $person, string $ptkType, \Illuminate\Support\Collection $recs, int $workDays): array
    {
        $hadirTepatWaktu = $recs->where('status', 'hadir')->where('is_terlambat', false)->count();
        $terlambatRecs = $recs->filter(fn($r) => $r->status === 'terlambat' || $r->is_terlambat);
        $terlambatCount = $terlambatRecs->count();
        $menitTerlambat = (int) $terlambatRecs->sum('menit_keterlambatan');
        $izin = $recs->where('status', 'izin')->count();
        $sakit = $recs->where('status', 'sakit')->count();
        $dinas = $recs->where('status', 'dinas')->count();
        $alpa = $recs->where('status', 'alpa')->count();

        $totalHadirFisik = $hadirTepatWaktu + $terlambatCount + $dinas;
        $totalTidakHadir = $izin + $sakit + $alpa;
        $totalRecorded = $recs->count();

        // Hitung total jam kerja reguler (jam_masuk s/d maks 15:00) & lembur yang disetujui Kepsek
        $totalMenitKerja = 0;
        $totalMenitLembur = 0;
        $lemburPendingCount = 0;
        foreach ($recs as $r) {
            $totalMenitKerja += TeacherAttendanceService::computeRegularWorkMinutes($r->jam_masuk, $r->jam_keluar, $r->status);
            if ($r->lembur_status === 'approved') {
                $totalMenitLembur += (int) $r->lembur_durasi_menit;
            } elseif ($r->lembur_status === 'pending') {
                $lemburPendingCount++;
            }
        }
        $totalMenitKeseluruhan = $totalMenitKerja + $totalMenitLembur;

        // Hitung persentase mulai dari 100% berdasarkan hari kerja efektif yang sudah berjalan.
        // Setiap ketidakhadiran (izin/sakit/alpa) akan mengurangi persentase dari 100%.
        if ($workDays <= 0) {
            $persentase = 100.0;
        } else {
            $persentase = round((max(0, $workDays - $totalTidakHadir) / $workDays) * 100, 1);
            if ($persentase > 100) $persentase = 100.0;
        }

        if ($persentase >= 95) {
            $predikat = 'Sangat Disiplin';
        } elseif ($persentase >= 85) {
            $predikat = 'Disiplin Baik';
        } elseif ($persentase >= 75) {
            $predikat = 'Cukup';
        } else {
            $predikat = 'Perlu Pembinaan';
        }

        $jamMasukSeconds = $recs
            ->pluck('jam_masuk')
            ->filter(fn($j) => is_string($j) && preg_match('/^\d{1,2}:\d{2}/', trim($j)))
            ->map(function ($j) {
                $parts = explode(':', trim($j));
                return ((int) $parts[0] * 3600) + ((int) ($parts[1] ?? 0) * 60) + ((int) ($parts[2] ?? 0));
            });

        $avgJamMasukDetik = $jamMasukSeconds->count() > 0 ? (int) round($jamMasukSeconds->avg()) : null;
        $rataRataJamMasuk = $avgJamMasukDetik !== null ? gmdate('H:i:s', $avgJamMasukDetik) : null;

        return [
            'id' => $person->id,
            'ptk_id' => $person->id,
            'ptk_type' => $ptkType,
            'nama_lengkap' => $person->nama_lengkap,
            'nip' => $ptkType === 'guru' ? ($person->nip ?: '-') : ($person->nik ?: '-'),
            'nik' => $person->nik ?: '-',
            'peran' => $ptkType === 'guru' ? ($person->jenis_ptk ?: 'Guru') : ($person->jabatan ?: 'Tendik'),
            'foto_path' => $person->foto_path,
            'hadir_tepat_waktu' => $hadirTepatWaktu,
            'terlambat' => $terlambatCount,
            'menit_terlambat' => $menitTerlambat,
            'izin' => $izin,
            'sakit' => $sakit,
            'dinas' => $dinas,
            'alpa' => $alpa,
            'total_hadir_fisik' => $totalHadirFisik,
            'total_recorded' => $totalRecorded,
            'total_menit_kerja' => $totalMenitKerja,
            'total_jam_kerja' => TeacherAttendanceService::formatMinutes($totalMenitKerja),
            'total_menit_lembur' => $totalMenitLembur,
            'total_jam_lembur' => TeacherAttendanceService::formatMinutes($totalMenitLembur),
            'total_menit_keseluruhan' => $totalMenitKeseluruhan,
            'total_jam_keseluruhan' => TeacherAttendanceService::formatMinutes($totalMenitKeseluruhan),
            'lembur_pending_count' => $lemburPendingCount,
            'persentase_kehadiran' => $persentase,
            'rata_rata_jam_masuk' => $rataRataJamMasuk,
            'avg_jam_masuk_detik' => $avgJamMasukDetik,
            'predikat' => $predikat,
            'logs' => $recs->map(function ($r) {
                $menitKerja = TeacherAttendanceService::computeRegularWorkMinutes($r->jam_masuk, $r->jam_keluar, $r->status);
                return [
                    'id' => $r->id,
                    'tanggal' => $r->tanggal->toDateString(),
                    'jam_masuk' => $r->jam_masuk,
                    'jam_keluar' => $r->jam_keluar,
                    'auto_checkout' => (bool) $r->auto_checkout,
                    'menit_kerja' => $menitKerja,
                    'jam_kerja_label' => TeacherAttendanceService::formatMinutes($menitKerja),
                    'lembur_diajukan' => (bool) $r->lembur_diajukan,
                    'lembur_jam_mulai' => $r->lembur_jam_mulai,
                    'lembur_jam_selesai' => $r->lembur_jam_selesai,
                    'lembur_durasi_menit' => (int) $r->lembur_durasi_menit,
                    'lembur_durasi_label' => TeacherAttendanceService::formatMinutes((int) $r->lembur_durasi_menit),
                    'lembur_alasan' => $r->lembur_alasan,
                    'lembur_status' => $r->lembur_status ?? 'none',
                    'lembur_catatan_kepsek' => $r->lembur_catatan_kepsek,
                    'status' => $r->status,
                    'is_terlambat' => (bool) $r->is_terlambat,
                    'menit_keterlambatan' => (int) $r->menit_keterlambatan,
                    'jarak_masuk_m' => $r->jarak_masuk_m,
                    'foto_masuk' => $r->foto_masuk,
                    'keterangan' => $r->keterangan,
                ];
            })->values(),
        ];
    }

    protected function buildTeacherRecapData(string $startDate, string $endDate, ?string $kategori = null, ?string $search = null): array
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        // Hitung Hari Efektif Belajar/Kerja yang SUDAH berjalan sampai hari ini
        // (agar awal bulan dimulai dari 100% dan langsung berkurang saat ada ketidakhadiran)
        $todayStr = now()->toDateString();
        $effectiveEndDate = $endDate > $todayStr ? $todayStr : $endDate;
        $workDays = $startDate <= $effectiveEndDate
            ? \App\Models\SchoolCalendar::countEffectiveWorkDays($startDate, $effectiveEndDate)
            : 0;

        TeacherAttendanceService::syncAutoAlphaRange($startDate, $effectiveEndDate);
        TeacherAttendanceService::syncAutoCheckout($startDate, $effectiveEndDate);

        $teachersQuery = \App\Models\Teacher::select('id', 'nip', 'nik', 'nama_lengkap', 'jenis_ptk', 'foto_path');
        $staffsQuery = \App\Models\Staff::select('id', 'nik', 'nama_lengkap', 'jabatan', 'foto_path');

        if ($search) {
            $teachersQuery->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nip', 'like', "%{$search}%")
                  ->orWhere('nik', 'like', "%{$search}%");
            });
            $staffsQuery->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nik', 'like', "%{$search}%");
            });
        }

        $teachers = ($kategori === 'tendik') ? collect() : $teachersQuery->get();
        $teacherUserIds = \App\Models\Teacher::pluck('user_id')->filter()->unique();
        $teacherNiks = \App\Models\Teacher::pluck('nik')->filter()->unique();

        $staffs = ($kategori === 'guru') ? collect() : $staffsQuery
            ->whereNotIn('user_id', $teacherUserIds)
            ->whereNotIn('nik', $teacherNiks)
            ->get();

        $attendances = TeacherAttendance::whereBetween('tanggal', [$startDate, $endDate])
            ->orderBy('tanggal', 'asc')
            ->orderBy('jam_masuk', 'asc')
            ->get();

        $teacherGroup = $attendances->whereNotNull('teacher_id')->groupBy('teacher_id');
        $staffGroup = $attendances->whereNotNull('staff_id')->groupBy('staff_id');

        $ptkList = collect();

        foreach ($teachers as $t) {
            $ptkList->push($this->buildPtkRecapRow($t, 'guru', $teacherGroup->get($t->id, collect()), $workDays));
        }

        foreach ($staffs as $s) {
            $ptkList->push($this->buildPtkRecapRow($s, 'tendik', $staffGroup->get($s->id, collect()), $workDays));
        }

        $rankingList = $ptkList
            ->sort(function (array $a, array $b) {
                if ($a['persentase_kehadiran'] !== $b['persentase_kehadiran']) {
                    return $b['persentase_kehadiran'] <=> $a['persentase_kehadiran'];
                }
                if ($a['total_hadir_fisik'] !== $b['total_hadir_fisik']) {
                    return $b['total_hadir_fisik'] <=> $a['total_hadir_fisik'];
                }
                if ($a['hadir_tepat_waktu'] !== $b['hadir_tepat_waktu']) {
                    return $b['hadir_tepat_waktu'] <=> $a['hadir_tepat_waktu'];
                }
                $aJam = $a['avg_jam_masuk_detik'] ?? PHP_INT_MAX;
                $bJam = $b['avg_jam_masuk_detik'] ?? PHP_INT_MAX;
                if ($aJam !== $bJam) {
                    return $aJam <=> $bJam;
                }
                if ($a['menit_terlambat'] !== $b['menit_terlambat']) {
                    return $a['menit_terlambat'] <=> $b['menit_terlambat'];
                }
                return strcmp($a['nama_lengkap'], $b['nama_lengkap']);
            })
            ->values()
            ->map(function (array $item, int $idx) {
                $item['peringkat'] = $idx + 1;
                return $item;
            });

        $rankMap = $rankingList->mapWithKeys(fn($item) => [$item['ptk_type'] . ':' . $item['ptk_id'] => $item['peringkat']]);
        $ptkList = $ptkList->map(function (array $item) use ($rankMap) {
            $item['peringkat'] = $rankMap[$item['ptk_type'] . ':' . $item['ptk_id']] ?? null;
            return $item;
        });

        $avgPersen = $ptkList->count() > 0 ? round($ptkList->avg('persentase_kehadiran'), 1) : 0;
        $summary = [
            'total_ptk' => $ptkList->count(),
            'total_hari_kerja' => $workDays,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'rata_rata_kehadiran' => $avgPersen,
            'total_hadir_tepat_waktu' => (int) $ptkList->sum('hadir_tepat_waktu'),
            'total_terlambat' => (int) $ptkList->sum('terlambat'),
            'total_menit_terlambat' => (int) $ptkList->sum('menit_terlambat'),
            'total_izin' => (int) $ptkList->sum('izin'),
            'total_sakit' => (int) $ptkList->sum('sakit'),
            'total_dinas' => (int) $ptkList->sum('dinas'),
            'total_alpa' => (int) $ptkList->sum('alpa'),
            'total_hadir_fisik' => (int) $ptkList->sum('total_hadir_fisik'),
        ];

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'total_hari_kerja' => $workDays,
            ],
            'summary' => $summary,
            'ptk_list' => $ptkList->values(),
            'ranking_list' => $rankingList->values(),
        ];
    }

    /**
     * Pengajuan lembur oleh Guru / Tendik pada baris presensi tertentu.
     */
    public function requestOvertime(Request $request, int $id): JsonResponse
    {
        $attendance = TeacherAttendance::with(['teacher:id,user_id,nama_lengkap', 'staff:id,user_id,nama_lengkap'])->findOrFail($id);
        $user = $request->user();

        $isOwner = ($attendance->teacher_id && $user->teacher && $attendance->teacher_id === $user->teacher->id)
            || ($attendance->staff_id && $user->staff && $attendance->staff_id === $user->staff->id);

        if (!$user->isAdmin() && !$isOwner) {
            return response()->json(['success' => false, 'message' => 'Anda tidak memiliki akses untuk mengajukan lembur pada presensi ini.'], 403);
        }

        if (!in_array($attendance->status, ['hadir', 'terlambat', 'dinas'], true)) {
            return response()->json(['success' => false, 'message' => 'Lembur hanya dapat diajukan pada hari dengan status hadir / terlambat / dinas.'], 422);
        }

        $validated = $request->validate([
            'lembur_jam_mulai' => ['nullable', 'date_format:H:i,H:i:s'],
            'lembur_jam_selesai' => ['required', 'date_format:H:i,H:i:s'],
            'lembur_alasan' => ['required', 'string', 'max:500'],
        ]);

        $mulai = $validated['lembur_jam_mulai'] ?? '15:00';
        if (strlen($mulai) === 5) $mulai .= ':00';
        $selesai = $validated['lembur_jam_selesai'];
        if (strlen($selesai) === 5) $selesai .= ':00';

        $durasiMenit = (int) floor((TeacherAttendanceService::timeToSeconds($selesai) - TeacherAttendanceService::timeToSeconds($mulai)) / 60);
        if ($durasiMenit <= 0) {
            return response()->json(['success' => false, 'message' => 'Jam selesai lembur harus lebih akhir dari jam mulai lembur.'], 422);
        }

        $attendance->update([
            'lembur_diajukan' => true,
            'lembur_jam_mulai' => $mulai,
            'lembur_jam_selesai' => $selesai,
            'lembur_durasi_menit' => $durasiMenit,
            'lembur_alasan' => $validated['lembur_alasan'],
            'lembur_status' => 'pending',
            'lembur_disetujui_oleh' => null,
            'lembur_disetujui_pada' => null,
            'lembur_catatan_kepsek' => null,
        ]);

        $nama = $attendance->teacher?->nama_lengkap ?? $attendance->staff?->nama_lengkap ?? $user->nama;
        $tglStr = $attendance->tanggal->toDateString();
        $durasiLabel = TeacherAttendanceService::formatMinutes($durasiMenit);
        $recipients = \App\Models\User::whereIn('role_id', [1, 2])->where('status', 'aktif')->get(['id']);
        foreach ($recipients as $rec) {
            if ($rec->id === $user->id) continue;
            \App\Models\InAppNotification::send(
                userId: $rec->id,
                judul: "Pengajuan Lembur: {$nama}",
                isi: "{$nama} mengajukan lembur pada {$tglStr} ({$durasiLabel}): {$validated['lembur_alasan']}",
                tipe: 'lembur',
                targetUrl: '/attendance-management?tab=teachers'
            );
            \App\Services\WebPushService::sendToUser(
                $rec->id,
                "Pengajuan Lembur: {$nama}",
                "{$nama} mengajukan lembur pada {$tglStr} ({$durasiLabel}): {$validated['lembur_alasan']}",
                '/attendance-management?tab=teachers'
            );
        }

        return response()->json([
            'success' => true,
            'message' => "Pengajuan lembur ({$durasiLabel}) berhasil dikirim untuk validasi Kepala Sekolah.",
            'data' => $attendance->fresh(),
        ]);
    }

    /**
     * Validasi pengajuan lembur oleh Kepala Sekolah / Admin (Setujui / Tolak).
     */
    public function reviewOvertime(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Hanya Kepala Sekolah / Admin yang dapat memvalidasi lembur.'], 403);
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'lembur_catatan_kepsek' => ['nullable', 'string', 'max:500'],
        ]);

        $attendance = TeacherAttendance::with(['teacher:id,user_id,nama_lengkap', 'staff:id,user_id,nama_lengkap'])->findOrFail($id);
        if (!$attendance->lembur_diajukan) {
            return response()->json(['success' => false, 'message' => 'Tidak ada pengajuan lembur pada data presensi ini.'], 422);
        }

        $attendance->update([
            'lembur_status' => $validated['decision'],
            'lembur_disetujui_oleh' => $user->id,
            'lembur_disetujui_pada' => now(),
            'lembur_catatan_kepsek' => $validated['lembur_catatan_kepsek'] ?? null,
        ]);

        $targetUserId = $attendance->teacher?->user_id ?? $attendance->staff?->user_id;
        if ($targetUserId) {
            $tglStr = $attendance->tanggal->toDateString();
            $isApproved = $validated['decision'] === 'approved';
            \App\Models\InAppNotification::send(
                userId: $targetUserId,
                judul: $isApproved ? "Lembur Disetujui ({$tglStr})" : "Lembur Ditolak ({$tglStr})",
                isi: $validated['lembur_catatan_kepsek'] ?: ($isApproved
                    ? 'Pengajuan lembur Anda telah disetujui dan masuk ke rekap jam kerja.'
                    : 'Pengajuan lembur Anda belum dapat disetujui.'),
                tipe: 'lembur',
                targetUrl: '/my-attendance-history'
            );
            \App\Services\WebPushService::sendToUser(
                $targetUserId,
                $isApproved ? "Lembur Disetujui ({$tglStr})" : "Lembur Ditolak ({$tglStr})",
                $validated['lembur_catatan_kepsek'] ?: ($isApproved
                    ? 'Pengajuan lembur Anda telah disetujui dan masuk ke rekap jam kerja.'
                    : 'Pengajuan lembur Anda belum dapat disetujui.'),
                '/my-attendance-history'
            );
        }

        return response()->json([
            'success' => true,
            'message' => $validated['decision'] === 'approved'
                ? 'Pengajuan lembur disetujui & ditambahkan ke rekap jam kerja.'
                : 'Pengajuan lembur ditolak.',
            'data' => $attendance->fresh(),
        ]);
    }
}
