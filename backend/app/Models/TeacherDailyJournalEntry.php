<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeacherDailyJournalEntry extends Model
{
    protected $fillable = [
        'journal_id',
        'schedule_ids',
        'entry_key',
        'jam_mulai',
        'jam_selesai',
        'label_sesi',
        'class_id',
        'subject_id',
        'jenis_entri',
        'sub_tipe_tugas',
        'judul_atau_materi',
        'catatan',
        'photo_path',
        'publish_to_activities',
        'teaching_evidence_id',
        'daily_activity_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'schedule_ids' => 'array',
            'publish_to_activities' => 'boolean',
        ];
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(TeacherDailyJournal::class, 'journal_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teachingEvidence(): BelongsTo
    {
        return $this->belongsTo(TeachingEvidence::class, 'teaching_evidence_id');
    }

    public function dailyActivity(): BelongsTo
    {
        return $this->belongsTo(DailyActivity::class, 'daily_activity_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(TeacherDailyJournalStudent::class, 'entry_id');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(StudentObservation::class, 'journal_entry_id');
    }
}
