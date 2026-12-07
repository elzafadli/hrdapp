<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftTeamMember extends Model
{
    use HasFactory;

    protected $table = 'shift_team_members';

    protected $fillable = [
        'shift_team_id',
        'emp_id',
        'is_leader',
    ];

    protected $casts = [
        'is_leader' => 'boolean',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(ShiftTeam::class, 'shift_team_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmpData::class, 'emp_id');
    }
}
