<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\TahfidzGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TahfidzGroupController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = TahfidzGroup::with([
            'schoolClass:id,nama',
            'teacher:id,nama_lengkap,nip',
            'teachers:id,nama_lengkap,nip',
            'students:id,nama_lengkap,nis,class_id',
            'students.schoolClass:id,nama',
        ])->withCount('students');

        if ($request->filled('jenis')) {
            $query->where('jenis', $request->query('jenis'));
        }

        if ($request->filled('class_id')) {
            $query->where('class_id', $request->query('class_id'));
        }

        if ($request->filled('teacher_id')) {
            $tid = (int) $request->query('teacher_id');
            $query->where(function ($q) use ($tid) {
                $q->where('teacher_id', $tid)
                    ->orWhereHas('teachers', fn ($qt) => $qt->where('teachers.id', $tid));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $groups = $query->orderBy('jenis')->orderBy('nama')->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar kelompok Tahfidz berhasil diambil.',
            'data' => $groups,
        ]);
    }

    public function myGroups(Request $request): JsonResponse
    {
        $user = $request->user();
        $teacher = $user->teacher;

        $query = TahfidzGroup::with([
            'teacher:id,nama_lengkap',
            'teachers:id,nama_lengkap',
            'students:id,nama_lengkap,nis,class_id',
        ])
            ->withCount('students')
            ->where('status', 'aktif');

        if ($teacher && !$user->isAdmin() && !$user->isPengawas()) {
            $query->where(function ($q) use ($teacher) {
                $q->where('teacher_id', $teacher->id)
                    ->orWhereHas('teachers', fn ($qt) => $qt->where('teachers.id', $teacher->id))
                    ->orWhere(function ($q2) {
                        $q2->whereNull('teacher_id')->whereDoesntHave('teachers');
                    });
            });
        }

        return response()->json([
            'success' => true,
            'message' => 'Kelompok Tahfidz binaan berhasil diambil.',
            'data' => $query->orderBy('jenis')->orderBy('nama')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Kepala Sekolah / Admin yang dapat menambah kelompok.',
            ], 403);
        }

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'jenis' => ['required', 'in:iqro_tahfidz,alquran_tahfidz,calistung_matrikulasi,calistung_akselerasi'],
            'class_id' => ['nullable', 'required_if:jenis,calistung_matrikulasi,calistung_akselerasi', 'exists:classes,id'],
            'teacher_id' => ['nullable', 'exists:teachers,id'],
            'teacher_ids' => ['nullable', 'array'],
            'teacher_ids.*' => ['integer', 'exists:teachers,id'],
            'target_juz_atau_jilid' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string'],
            'status' => ['nullable', 'in:aktif,nonaktif'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
        ]);

        $teacherIds = $validated['teacher_ids'] ?? (!empty($validated['teacher_id']) ? [(int) $validated['teacher_id']] : []);

        $activeYear = AcademicYear::getActive();
        $group = TahfidzGroup::create([
            'academic_year_id' => $activeYear?->id,
            'nama' => $validated['nama'],
            'jenis' => $validated['jenis'],
            'class_id' => $validated['class_id'] ?? null,
            'teacher_id' => $teacherIds[0] ?? null,
            'target_juz_atau_jilid' => $validated['target_juz_atau_jilid'] ?? null,
            'keterangan' => $validated['keterangan'] ?? null,
            'status' => $validated['status'] ?? 'aktif',
        ]);

        $group->teachers()->sync($teacherIds);

        if (array_key_exists('student_ids', $validated)) {
            $group->students()->sync($validated['student_ids'] ?? []);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kelompok Tahfidz berhasil dibuat.',
            'data' => $group->load(['teacher:id,nama_lengkap', 'teachers:id,nama_lengkap', 'students:id,nama_lengkap,nis,class_id'])->loadCount('students'),
        ], 201);
    }

    public function update(Request $request, TahfidzGroup $tahfidzGroup): JsonResponse
    {
        if (!$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Kepala Sekolah / Admin yang dapat mengubah kelompok.',
            ], 403);
        }

        $validated = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:100'],
            'jenis' => ['sometimes', 'required', 'in:iqro_tahfidz,alquran_tahfidz,calistung_matrikulasi,calistung_akselerasi'],
            'class_id' => ['nullable', 'exists:classes,id'],
            'teacher_id' => ['nullable', 'exists:teachers,id'],
            'teacher_ids' => ['nullable', 'array'],
            'teacher_ids.*' => ['integer', 'exists:teachers,id'],
            'target_juz_atau_jilid' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string'],
            'status' => ['nullable', 'in:aktif,nonaktif'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
        ]);

        $hasTeacherIds = array_key_exists('teacher_ids', $validated);
        $teacherIds = $hasTeacherIds
            ? ($validated['teacher_ids'] ?? [])
            : (array_key_exists('teacher_id', $validated) && $validated['teacher_id'] ? [(int) $validated['teacher_id']] : null);

        $tahfidzGroup->update([
            'nama' => $validated['nama'] ?? $tahfidzGroup->nama,
            'jenis' => $validated['jenis'] ?? $tahfidzGroup->jenis,
            'class_id' => array_key_exists('class_id', $validated) ? $validated['class_id'] : $tahfidzGroup->class_id,
            'teacher_id' => $teacherIds !== null ? ($teacherIds[0] ?? null) : $tahfidzGroup->teacher_id,
            'target_juz_atau_jilid' => array_key_exists('target_juz_atau_jilid', $validated) ? $validated['target_juz_atau_jilid'] : $tahfidzGroup->target_juz_atau_jilid,
            'keterangan' => array_key_exists('keterangan', $validated) ? $validated['keterangan'] : $tahfidzGroup->keterangan,
            'status' => $validated['status'] ?? $tahfidzGroup->status,
        ]);

        if ($teacherIds !== null) {
            $tahfidzGroup->teachers()->sync($teacherIds);
        }

        if (array_key_exists('student_ids', $validated)) {
            $tahfidzGroup->students()->sync($validated['student_ids'] ?? []);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kelompok Tahfidz berhasil diperbarui.',
            'data' => $tahfidzGroup->fresh(['teacher:id,nama_lengkap', 'teachers:id,nama_lengkap', 'students:id,nama_lengkap,nis,class_id'])->loadCount('students'),
        ]);
    }

    public function destroy(Request $request, TahfidzGroup $tahfidzGroup): JsonResponse
    {
        if (!$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Kepala Sekolah / Admin yang dapat menghapus kelompok.',
            ], 403);
        }

        $tahfidzGroup->delete();

        return response()->json([
            'success' => true,
            'message' => 'Kelompok Tahfidz berhasil dihapus.',
        ]);
    }
}
