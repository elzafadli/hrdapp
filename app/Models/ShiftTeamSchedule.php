<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftTeamSchedule extends Model
{
    use HasFactory;

    protected $table = 'shift_team_schedules';

    protected $fillable = [
        'shift_team_id',
        'date',
        'shift_type_id',
        'shift_code',
        'is_off',
        'notes',
        'uploaded_by',
    ];

    protected $casts = [
        'date' => 'date',
        'is_off' => 'boolean',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(ShiftTeam::class, 'shift_team_id');
    }

    public function shiftType(): BelongsTo
    {
        return $this->belongsTo(ShiftType::class, 'shift_type_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
