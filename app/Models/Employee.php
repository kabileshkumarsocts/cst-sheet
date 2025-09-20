<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'shift_timing',
        'is_active',
        'is_fixed'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_fixed' => 'boolean'
    ];

    /**
     * Get the roster entries for this employee
     */
    public function rosterEntries()
    {
        return $this->hasMany(RosterEntry::class);
    }

    /**
     * Check if this is Subalakshmi
     */
    public function isSubalakshmi(): bool
    {
        return strtolower($this->name) === 'subalakshmi';
    }
}
