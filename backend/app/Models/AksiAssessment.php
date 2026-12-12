<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AksiAssessment extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'class_id',
        'academic_year_id',
        'semester',
        'no_surat',
        'scores',
        'jumlah',
        'indeks_prestasi',
        'predikat',
        'keterangan',
        'tanggal_rapor',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'scores' => 'array',
            'jumlah' => 'float',
            'indeks_prestasi' => 'float',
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

    public static function scoreToLetter(?float $score): ?string
    {
        if ($score === null) {
            return null;
        }
        if ($score >= 3.9) {
            return 'A';
        }
        if ($score >= 3.65) {
            return 'A-';
        }
        if ($score >= 3.3) {
            return 'B+';
        }
        if ($score >= 2.8) {
            return 'B';
        }
        return 'C';
    }

    public static function ipToPredikat(?float $ip): ?string
    {
        if ($ip === null) {
            return null;
        }
        if ($ip >= 3.65) {
            return 'Mumtaz';
        }
        if ($ip >= 3.3) {
            return 'Jayyid Jiddan';
        }
        if ($ip >= 2.8) {
            return 'Jayyid';
        }
        return 'Maqbul';
    }
}
