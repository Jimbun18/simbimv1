<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TahfidzGroup extends Model
{
    protected $fillable = [
        'academic_year_id',
        'nama',
        'jenis',
        'class_id',
        'teacher_id',
        'target_juz_atau_jilid',
        'keterangan',
        'status',
    ];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(Teacher::class, 'tahfidz_group_teachers', 'group_id', 'teacher_id')
            ->withTimestamps()
            ->orderBy('nama_lengkap');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'tahfidz_group_students', 'group_id', 'student_id')
            ->withTimestamps()
            ->orderBy('nama_lengkap');
    }
}
