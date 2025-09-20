<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RosterEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'roster_id',
        'employee_id',
        'work_date',
        'day_name',
        'assigned_shift',
        'is_weekoff',
        'is_covering'
    ];

    protected $casts = [
        'work_date' => 'date',
        'is_weekoff' => 'boolean',
        'is_covering' => 'boolean'
    ];

    /**
     * Get the roster this entry belongs to
     */
    public function roster()
    {
        return $this->belongsTo(Roster::class);
    }

    /**
     * Get the employee this entry belongs to
     */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
