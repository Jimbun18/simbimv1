<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiniyahAssessment extends Model
{
    protected $fillable = [
        'student_id',
        'class_id',
        'academic_year_id',
        'scores',
        'attendance',
        'personality',
        'keputusan',
        'keputusan_kelas',
        'kepala_madrasah_nama',
        'tanggal_rapor',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'scores' => 'array',
            'attendance' => 'array',
            'personality' => 'array',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }
}
