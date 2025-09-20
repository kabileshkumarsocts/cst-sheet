<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Roster extends Model
{
    use HasFactory;

    protected $fillable = [
        'roster_date',
        'month',
        'year',
        'schedule_data'
    ];

    protected $casts = [
        'roster_date' => 'date',
        'schedule_data' => 'array'
    ];

    /**
     * Get the roster entries for this roster
     */
    public function rosterEntries()
    {
        return $this->hasMany(RosterEntry::class);
    }

    /**
     * Get roster for a specific month and year
     */
    public static function getForMonth(int $year, int $month)
    {
        return static::where('year', $year)
                    ->where('month', $month)
                    ->first();
    }
}
