<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherDailyJournalStudent extends Model
{
    protected $fillable = [
        'entry_id',
        'student_id',
        'kelompok',
        'progres',
        'nilai',
        'catatan',
        'learning_progress_id',
    ];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(TeacherDailyJournalEntry::class, 'entry_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function learningProgress(): BelongsTo
    {
        return $this->belongsTo(LearningProgress::class, 'learning_progress_id');
    }
}
