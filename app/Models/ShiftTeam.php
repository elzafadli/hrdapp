<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftTeam extends Model
{
    use HasFactory;

    protected $table = 'shift_teams';

    protected $fillable = [
        'name',
        'code',
        'company_id',
        'project_id',
        'color',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function teamMembers(): HasMany
    {
        return $this->hasMany(ShiftTeamMember::class, 'shift_team_id');
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(EmpData::class, 'shift_team_members', 'shift_team_id', 'emp_id')
            ->withPivot(['is_leader'])
            ->withTimestamps();
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ShiftTeamSchedule::class, 'shift_team_id');
    }
}
