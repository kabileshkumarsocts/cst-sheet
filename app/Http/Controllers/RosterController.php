<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\Holiday;
use App\Services\GoogleSheetsService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class RosterController extends Controller
{
    private $coreShifts = [
        'day' => '08:00 AM – 06:00 PM',       
        'evening' => '06:00 PM – 04:00 AM',
        'night' => '10:00 PM – 08:00 AM'
    ];
    // ADD THIS: Define public holidays for the year
    private $publicHolidays = [
        '2024-01-26' => 'Republic Day',
        '2024-03-08' => 'Holi',
        '2024-04-14' => 'Ambedkar Jayanti',
        '2024-05-01' => 'Labour Day',
        '2024-08-15' => 'Independence Day',
        '2024-10-02' => 'Gandhi Jayanti',
        '2024-10-24' => 'Dussehra',
        '2024-11-12' => 'Diwali',
        '2024-11-15' => 'Guru Nanak Jayanti',
        '2024-12-25' => 'Christmas',
        
        // Add 2025 holidays
        '2025-01-26' => 'Republic Day',
        '2025-03-14' => 'Holi',
        '2025-04-14' => 'Ambedkar Jayanti',
        '2025-05-01' => 'Labour Day',
        '2025-08-15' => 'Independence Day',
        '2025-10-02' => 'Gandhi Jayanti',
        '2025-12-25' => 'Christmas',
        // Add more years as needed
    ];

    private function countHolidaysForCompOff(int $year, int $month): int
    {
        $currentMonthStart = Carbon::createFromDate($year, $month, 1);
        $currentMonthEnd = $currentMonthStart->copy()->endOfMonth();
        $prevMonthStart = $currentMonthStart->copy()->subMonth()->startOfMonth();
        $prevMonthEnd = $currentMonthStart->copy()->subMonth()->endOfMonth();
        
        $holidaysCount = 0;
        
        foreach ($this->publicHolidays as $date => $name) {
            $holidayDate = Carbon::parse($date);
            
            // Count holidays in current month and previous month
            if ($holidayDate->between($prevMonthStart, $prevMonthEnd) || 
                $holidayDate->between($currentMonthStart, $currentMonthEnd)) {
                $holidaysCount++;
            }
        }
        
        return $holidaysCount;
    }

    /**
     * Display the roster generation form
     */
    public function index()
    {
        return view('roster.index');
    }

    /**
     * Generate roster for specified month/year
     */
    public function generateRoster(Request $request)
    {
        $request->validate([
            'year' => 'required|integer|min:2024|max:2030',
            'month' => 'required|integer|min:1|max:12',
            'extra_holidays' => 'nullable|integer|min:0|max:5' // Manual override
        ]);

        $year = $request->input('year');
        $month = $request->input('month');
        $extraHolidays = $request->input('extra_holidays', 0);

        try {
            $rosterData = $this->generateRosterData($year, $month, $extraHolidays);
            
            // Export to Google Sheets (keep existing)
            $googleSheetsUrl = null;
            try {
                $googleSheetsService = new GoogleSheetsService();
                $exportSuccess = $googleSheetsService->exportRoster($rosterData);
                if ($exportSuccess) {
                    $googleSheetsUrl = $googleSheetsService->getSheetUrl();
                }
            } catch (\Exception $e) {
                \Log::error('Google Sheets export failed: ' . $e->getMessage());
            }
            
            return view('roster.schedule', compact('rosterData', 'googleSheetsUrl'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Generate roster for specified month/year
     */
    public function generateRosterData(int $year, int $month, int $extraHolidays = 0): array
{
    $employees = Employee::where('is_active', true)->get();

    if ($employees->isEmpty()) {
        throw new \Exception('No active employees found');
    }

    $startDate = Carbon::createFromDate($year, $month, 1);
    $endDate = $startDate->copy()->endOfMonth();

    // Previous month date range
    $prevMonthStart = $startDate->copy()->subMonth()->startOfMonth();
    $prevMonthEnd = $startDate->copy()->subMonth()->endOfMonth();

    // Get public holidays for previous month only
    $publicHolidaysPrevMonth = [];
    foreach ($this->publicHolidays as $date => $name) {
        $holidayDate = Carbon::parse($date);
        if ($holidayDate->between($prevMonthStart, $prevMonthEnd)) {
            $publicHolidaysPrevMonth[$date] = $name;
        }
    }

    // Get holidays from DB for current month (if needed)
    $dbHolidaysCurrentMonth = Holiday::whereBetween('holiday_date', [$startDate, $endDate])
        ->pluck('holiday_name', 'holiday_date')
        ->toArray();

    // Merge DB holidays and public holidays for current month (for info only, no comp offs assigned)
    $publicHolidaysCurrentMonth = [];
    foreach ($this->publicHolidays as $date => $name) {
        $holidayDate = Carbon::parse($date);
        if ($holidayDate->between($startDate, $endDate)) {
            $publicHolidaysCurrentMonth[$date] = $name;
        }
    }
    $holidaysCurrentMonth = array_merge($dbHolidaysCurrentMonth, $publicHolidaysCurrentMonth);

    $daysInMonth = $startDate->daysInMonth;
    $rosterMatrix = $this->initializeRosterMatrix($employees, $year, $month, $daysInMonth);

    // Calculate comp offs ONLY for previous month public holidays + manual extra holidays
    $compOffsCount = count($publicHolidaysPrevMonth) + $extraHolidays;

    // Allocate weekoffs with comp offs count (6 weekoffs + comp offs)
    $this->allocateWeekoffsWithCompOffs($rosterMatrix, $employees, $startDate, $holidaysCurrentMonth, $compOffsCount);
    $targetWeekoffs = 6 + $extraHolidays; // or whatever logic you already use
$this->finalizeWeekoffsExactCount($rosterMatrix, $employees, $targetWeekoffs);

    $this->ensureDailyCoverage($rosterMatrix, $employees);

    $this->validateConstraintsWithCompOffs($rosterMatrix, $employees, $compOffsCount);

    return [
        'roster_matrix' => $rosterMatrix,
        'employees' => $employees,
        'year' => $year,
        'month' => $month,
        'holidays_current_month' => $holidaysCurrentMonth,
        'public_holidays_prev_month' => $publicHolidaysPrevMonth,
        'comp_offs_assigned' => $compOffsCount,
        'extra_holidays' => $extraHolidays,
    ];
}



    /**
     * Initialize roster matrix with default shifts
     */
    private function initializeRosterMatrix($employees, int $year, int $month, int $daysInMonth): array
    {
        $rosterMatrix = [];
        
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = Carbon::createFromDate($year, $month, $d);
            $row = [
                'date' => $date->format('d/m/Y'),
                'day' => $date->format('l'),
                'employees' => []
            ];

            foreach ($employees as $emp) {
                // Subalakshmi always gets day shift when working
                $assigned = $this->isSubalakshmi($emp) ? $this->coreShifts['day'] : $emp->shift_timing;
                
                $row['employees'][$emp->id] = [
                    'name' => $emp->name,
                    'assigned' => $assigned,
                    'is_weekoff' => false,
                    'is_covering' => false,
                ];
            }
            
            $rosterMatrix[] = $row;
        }
        
        return $rosterMatrix;
    }

    /**
     * Allocate exactly 6 weekoffs per employee per month using controlled rotation
     */
private function allocateWeekoffsWithCompOffs(array &$rosterMatrix, $employees, Carbon $startDate, array $holidays, int $compOffs): void
{
    $daysInMonth = count($rosterMatrix);
    $totalEmployees = count($employees);
    $employeesList = $employees->values();

    // Initialize weekoff counter for each employee
    $weekoffCount = array_fill(0, $totalEmployees, 0);

    // Dynamic target based on comp offs
    $targetWeekoffs = 6 + $compOffs;

    // Step 1: Initial assignment using original rotation logic
    for ($dayIndex = 0; $dayIndex < $daysInMonth; $dayIndex++) {
        $dateYmd = Carbon::createFromFormat('d/m/Y', $rosterMatrix[$dayIndex]['date'])->format('Y-m-d');
        $isPublicHoliday = isset($holidays[$dateYmd]);
        $weekoffsToday = 0;
        $maxWeekoffsPerDay = $isPublicHoliday ? 2 : 1;

        // Find candidates who need more weekoffs
        $candidates = [];
        foreach ($employeesList as $empIndex => $employee) {
            if ($weekoffCount[$empIndex] < $targetWeekoffs &&
                !$this->wouldCreateExcessiveConsecutiveWeekoffs($rosterMatrix, $employee->id, $dayIndex) &&
                (!$isPublicHoliday && !$this->wouldCreateSameWeekoffForSubalakshmiNethaji($rosterMatrix, $employee, $dayIndex)) &&
                (!$isPublicHoliday && !$this->wouldCreateSameWeekoffForYabaseSurendar($rosterMatrix, $employee, $dayIndex))
            ) {
                $candidates[] = [
                    'index' => $empIndex,
                    'employee' => $employee,
                    'current_offs' => $weekoffCount[$empIndex],
                    'priority' => $this->calculateWeekoffPriority($rosterMatrix, $dayIndex, $empIndex)
                ];
            }
        }

        // Sort candidates by current offs and priority
        usort($candidates, function($a, $b) {
            return $a['current_offs'] - $b['current_offs'] ?: $b['priority'] - $a['priority'];
        });

        // Assign weekoffs up to daily limit
        foreach ($candidates as $candidate) {
            if ($weekoffsToday >= $maxWeekoffsPerDay) break;
            $empIndex = $candidate['index'];
            $employee = $candidate['employee'];

            $rosterMatrix[$dayIndex]['employees'][$employee->id]['is_weekoff'] = true;
            $rosterMatrix[$dayIndex]['employees'][$employee->id]['assigned'] = 'WEEKOFF';
            $weekoffCount[$empIndex]++;
            $weekoffsToday++;
        }
    }

    // Step 2: Ensure exact weekoffs using Sunday/Public holiday prioritization
    foreach ($employeesList as $empIndex => $employee) {
        $currentWeekoffs = $weekoffCount[$empIndex];
        if ($currentWeekoffs < $targetWeekoffs) {
            $this->addWeekoffsToReachTargetWithConstraints($rosterMatrix, $employee, $targetWeekoffs - $currentWeekoffs, $holidays);
        } elseif ($currentWeekoffs > $targetWeekoffs) {
            $this->removeExcessWeekoffsStrict($rosterMatrix, $employee, $currentWeekoffs - $targetWeekoffs);
        }
    }
}


    /**
     * Calculate priority for weekoff assignment (higher = more priority)
     */
    private function calculateWeekoffPriority(array $rosterMatrix, int $dayIndex, int $empIndex): int
    {
        $priority = 0;
        
        // Higher priority for Sundays
        if ($rosterMatrix[$dayIndex]['day'] === 'Sunday') {
            $priority += 10;
        }
        
        // Higher priority if employee has been working many consecutive days
        $consecutiveWork = 0;
        for ($i = $dayIndex - 1; $i >= 0; $i--) {
            $empData = array_values($rosterMatrix[$i]['employees'])[$empIndex] ?? null;
            if ($empData && !$empData['is_weekoff']) {
                $consecutiveWork++;
            } else {
                break;
            }
        }
        
        $priority += min($consecutiveWork, 5); // Cap at 5 for priority calculation
        
        return $priority;
    }

    /**
     * Remove excess weekoffs strictly - remove exactly the specified number
     */
    private function removeExcessWeekoffsStrict(array &$rosterMatrix, $employee, int $toRemove): void
    {
        $weekoffDays = [];
        
        // Find all weekoff days
        foreach ($rosterMatrix as $dayIndex => $dayData) {
            if ($dayData['employees'][$employee->id]['is_weekoff']) {
                $weekoffDays[] = [
                    'index' => $dayIndex,
                    'day' => $dayData['day'],
                    'is_sunday' => $dayData['day'] === 'Sunday'
                ];
            }
        }
        
        // Sort to remove non-Sundays first
        usort($weekoffDays, function($a, $b) {
            if ($a['is_sunday'] && !$b['is_sunday']) return 1;
            if (!$a['is_sunday'] && $b['is_sunday']) return -1;
            return 0;
        });
        
        // Remove exactly the required number
        for ($i = 0; $i < $toRemove && $i < count($weekoffDays); $i++) {
            $dayIndex = $weekoffDays[$i]['index'];
            $rosterMatrix[$dayIndex]['employees'][$employee->id]['is_weekoff'] = false;
            $rosterMatrix[$dayIndex]['employees'][$employee->id]['assigned'] = $this->isSubalakshmi($employee) ? $this->coreShifts['day'] : $employee->shift_timing;
            $rosterMatrix[$dayIndex]['employees'][$employee->id]['is_covering'] = false;
        }
    }
    private function wouldCreateSameWeekoffForSubalakshmiNethaji(array &$rosterMatrix, $employee, int $dayIndex): bool
    {
        $isSubalakshmi = $this->isSubalakshmi($employee);
        $isNethaji = strtolower($employee->name) === 'nethaji';
        
        if (!$isSubalakshmi && !$isNethaji) {
            return false; // Not relevant for other employees
        }
        
        // Find the other person (Subalakshmi or Nethaji)
        $otherPersonId = null;
        foreach ($rosterMatrix[$dayIndex]['employees'] as $empId => $empData) {
            $empName = strtolower($empData['name']);
            if ($isSubalakshmi && $empName === 'nethaji') {
                $otherPersonId = $empId;
                break;
            } elseif ($isNethaji && $empName === 'subalakshmi') {
                $otherPersonId = $empId;
                break;
            }
        }
        
        // Check if the other person already has weekoff on this day
        if ($otherPersonId && $rosterMatrix[$dayIndex]['employees'][$otherPersonId]['is_weekoff']) {
            return true;
        }
        
        return false;
    }
    /**
     * Add weekoffs to reach target count with strict daily limits
     */
    private function addWeekoffsToReachTargetWithConstraints(array &$rosterMatrix, $employee, int $needed, array $holidays): void
    {
        $added = 0;
        
        for ($attempt = 0; $attempt < $needed; $attempt++) {
            $bestDay = null;
            $bestScore = -1;
            
            // Find the best day to add a weekoff
            foreach ($rosterMatrix as $dayIndex => $dayData) {
                $dateYmd = Carbon::createFromFormat('d/m/Y', $dayData['date'])->format('Y-m-d');
                $isPublicHoliday = isset($holidays[$dateYmd]);
                
                // Skip if already off
                if ($dayData['employees'][$employee->id]['is_weekoff']) continue;
                
                // Check consecutive weekoffs constraint
                if ($this->wouldCreateExcessiveConsecutiveWeekoffs($rosterMatrix, $employee->id, $dayIndex)) continue;
                
                // NEW: Check Yabase-Surendar same day constraint (except on public holidays)
                if (!$isPublicHoliday && $this->wouldCreateSameWeekoffForYabaseSurendar($rosterMatrix, $employee, $dayIndex)) continue;
                
                // Count current weekoffs on this day
                $dayWeekoffs = 0;
                foreach ($dayData['employees'] as $empData) {
                    if ($empData['is_weekoff']) $dayWeekoffs++;
                }
                
                // Ensure minimum working employees (ALWAYS at least 3 working)
                $totalEmployees = count($dayData['employees']);
                $workingCount = $totalEmployees - $dayWeekoffs;
                if ($workingCount < 4) continue; // Ensures at least 3 remain working after adding this weekoff
                
                // Score: prefer days with fewer weekoffs, and Sundays (for regular days)
                $score = (10 - $dayWeekoffs);
                if (!$isPublicHoliday && $dayData['day'] === 'Sunday') $score += 5;
                if ($isPublicHoliday) $score += 3; // Slight preference for public holidays
                
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestDay = $dayIndex;
                }
            }
            
            if ($bestDay !== null) {
                $rosterMatrix[$bestDay]['employees'][$employee->id]['is_weekoff'] = true;
                $rosterMatrix[$bestDay]['employees'][$employee->id]['assigned'] = 'WEEKOFF';
                $rosterMatrix[$bestDay]['employees'][$employee->id]['is_covering'] = false;
                $added++;
            } else {
                break; // Can't add more without violating constraints
            }
        }
    }

    /**
     * Check if assigning weekoff would create >2 consecutive weekoffs
     */
    private function wouldCreateExcessiveConsecutiveWeekoffs(array &$rosterMatrix, int $empId, int $dayIndex): bool
    {
        $consecutive = 1; // Including the day we're about to assign
        
        // Check backwards
        for ($i = $dayIndex - 1; $i >= 0; $i--) {
            if ($rosterMatrix[$i]['employees'][$empId]['is_weekoff']) {
                $consecutive++;
            } else {
                break;
            }
        }
        
        // Check forwards
        for ($i = $dayIndex + 1; $i < count($rosterMatrix); $i++) {
            if ($rosterMatrix[$i]['employees'][$empId]['is_weekoff']) {
                $consecutive++;
            } else {
                break;
            }
        }
        
        return $consecutive > 2;
    }

    /**
     * Ensure daily coverage of 3 core shifts with balanced coverage assignment
     */
    private function ensureDailyCoverage(array &$rosterMatrix, $employees): void
    {
        // Track coverage count for each employee to distribute fairly
        $coverageCount = [];
        foreach ($employees as $employee) {
            $coverageCount[$employee->id] = 0;
        }

        foreach ($rosterMatrix as &$dayData) {
            $workingEmployees = [];
            $shiftCoverage = [];

            // Analyze current coverage
            foreach ($dayData['employees'] as $empId => $empData) {
                if (!$empData['is_weekoff']) {
                    $workingEmployees[] = $empId;
                    $shift = $this->getBaseShift($empData['assigned']);
                    if (in_array($shift, $this->coreShifts)) {
                        $shiftCoverage[$shift][] = $empId;
                    }
                }
            }

            // Special rule: If Subalakshmi is off, ONLY Nethaji covers day shift
            $subalakshmi = $employees->firstWhere('name', 'Subalakshmi');
            $nethaji = $employees->firstWhere('name', 'Nethaji');
            
            if ($subalakshmi && $nethaji && 
                $dayData['employees'][$subalakshmi->id]['is_weekoff'] && 
                !$dayData['employees'][$nethaji->id]['is_weekoff']) {
                
                $dayData['employees'][$nethaji->id]['assigned'] = $this->coreShifts['day'] . ' (Covering)';
                $dayData['employees'][$nethaji->id]['is_covering'] = true;
                $shiftCoverage[$this->coreShifts['day']][] = $nethaji->id;
                $coverageCount[$nethaji->id]++;
            }

            // Ensure each core shift is covered using balanced assignment
            foreach ($this->coreShifts as $shiftName => $shiftTime) {
                if (empty($shiftCoverage[$shiftTime])) {
                    $totalWorking = count($workingEmployees);
                      \Log::warning("Uncovered shift detected: {$shiftName} ({$shiftTime}) on {$dayData['date']}");
                    if ($totalWorking < 3) {
                        continue; // Skip coverage assignment if it would violate minimum
                    }
                    // Find best candidate for coverage (exclude Subalakshmi, prefer least covering)
                    $candidates = [];
                    foreach ($workingEmployees as $empId) {
    $employee = $employees->find($empId);
    if ($this->isSubalakshmi($employee)) continue; // Never use Subalakshmi for coverage

    if (strtolower($employee->name) === 'nethaji') {
        // Nethaji only covers day shift
        if ($shiftName !== 'day') {
            continue;
        }
    } else {
        // Other employees cannot cover day shift if Subalakshmi is off
        if ($shiftName === 'day') {
            $subalakshmi = $employees->firstWhere('name', 'Subalakshmi');
            if ($subalakshmi && isset($dayData['employees'][$subalakshmi->id]) && $dayData['employees'][$subalakshmi->id]['is_weekoff']) {
                continue;
            }
        }
    }

    $candidates[] = [
        'id' => $empId,
        'employee' => $employee,
        'coverage_count' => $coverageCount[$empId],
        'is_fixed' => $employee->is_fixed ?? false
    ];
    
}


                    // Sort candidates: prefer non-fixed, then least coverage count
                    usort($candidates, function($a, $b) {
                        if ($a['is_fixed'] != $b['is_fixed']) {
                            return $a['is_fixed'] ? 1 : -1;
                        }
                        return $a['coverage_count'] - $b['coverage_count'];
                    });

                    if (!empty($candidates && $totalWorking >= 3)) {
                        $chosen = $candidates[0];
                        $empId = $chosen['id'];
                        $dayData['employees'][$empId]['assigned'] = $shiftTime . ' (Covering)';
                        $dayData['employees'][$empId]['is_covering'] = true;
                        $shiftCoverage[$shiftTime][] = $empId;
                        $coverageCount[$empId]++;
                    }
                    
                }

                // Cap evening shift at 2 people - redistribute excess to other shifts
                if ($shiftName === 'evening' && count($shiftCoverage[$shiftTime] ?? []) > 2) {
                    $excess = array_slice($shiftCoverage[$shiftTime], 2);
                    foreach ($excess as $empId) {
                        $employee = $employees->find($empId);
                        if ($this->isSubalakshmi($employee)) continue;
                        
                        // Move to night shift if uncovered, else day shift (but day only for Nethaji)
                        $targetShift = null;
                        if (empty($shiftCoverage[$this->coreShifts['night']])) {
                            $targetShift = $this->coreShifts['night'];
                        } elseif (empty($shiftCoverage[$this->coreShifts['day']]) && $employee->name === 'Nethaji') {
                            $targetShift = $this->coreShifts['day'];
                        }
                        
                        if ($targetShift) {
                            $dayData['employees'][$empId]['assigned'] = $targetShift . ' (Covering)';
                            $dayData['employees'][$empId]['is_covering'] = true;
                            
                            // Update coverage tracking
                            $shiftCoverage[$shiftTime] = array_diff($shiftCoverage[$shiftTime], [$empId]);
                            $shiftCoverage[$targetShift][] = $empId;
                        }
                        break;
                    }
                }
            }
        }
    }

    /**
     * Validate and enforce all constraints
     */
   private function validateConstraintsWithCompOffs(array &$rosterMatrix, $employees, int $compOffs): void
    {
        $targetWeekoffs = 6 + $compOffs; // Dynamic target
        
        foreach ($employees as $employee) {
            // Use dynamic target
            $this->enforceExactWeekoffCount($rosterMatrix, $employee, $targetWeekoffs);
            
            // Keep all existing constraints (NO CHANGE)
            $this->enforceStreakConstraints($rosterMatrix, $employee);
            $this->enforceWeeklyMinimum($rosterMatrix, $employee);
            
            // NEW: Enforce Subalakshmi-Nethaji constraint AND Yabase-Surendar constraint across the month
            $this->enforceSubalakshmiNethajiConstraint($rosterMatrix, $employee);
            $this->enforceYabaseSurendarConstraint($rosterMatrix, $employee);
        }
    }

    // NEW: Enforce that Subalakshmi and Nethaji don't have weekoff on same day
    private function enforceSubalakshmiNethajiConstraint(array &$rosterMatrix, $employee): void
    {
        $isSubalakshmi = $this->isSubalakshmi($employee);
        $isNethaji = strtolower($employee->name) === 'nethaji';
        
        if (!$isSubalakshmi && !$isNethaji) {
            return; // Not relevant for other employees
        }
        
        foreach ($rosterMatrix as $dayIndex => &$dayData) {
            // Skip public holidays (they can both have weekoff)
            $dateYmd = Carbon::createFromFormat('d/m/Y', $dayData['date'])->format('Y-m-d');
            $isPublicHoliday = false;
            foreach ($this->publicHolidays as $holidayDate => $holidayName) {
                if ($holidayDate === $dateYmd) {
                    $isPublicHoliday = true;
                    break;
                }
            }
            if ($isPublicHoliday) continue;
            
            // Check if both have weekoff on same day
            $subalakshmiId = null;
            $nethajiId = null;
            $subalakshmiOff = false;
            $nethajiOff = false;
            
            foreach ($dayData['employees'] as $empId => $empData) {
                $empName = strtolower($empData['name']);
                if ($empName === 'subalakshmi') {
                    $subalakshmiId = $empId;
                    $subalakshmiOff = $empData['is_weekoff'];
                } elseif ($empName === 'nethaji') {
                    $nethajiId = $empId;
                    $nethajiOff = $empData['is_weekoff'];
                }
            }
            
            // If both have weekoff, remove one (prefer to keep Subalakshmi's weekoff)
            if ($subalakshmiOff && $nethajiOff && $subalakshmiId && $nethajiId) {
                // Remove Nethaji's weekoff
                $dayData['employees'][$nethajiId]['is_weekoff'] = false;
                $dayData['employees'][$nethajiId]['assigned'] = $this->getOriginalShift($nethajiId, $rosterMatrix);
                $dayData['employees'][$nethajiId]['is_covering'] = false;
            }
        }
    }
    private function enforceYabaseSurendarConstraint(array &$rosterMatrix, $employee): void
    {
        $isYabase = strtolower($employee->name) === 'yabase';
        $isSurendar = strtolower($employee->name) === 'surendar';
        
        if (!$isYabase && !$isSurendar) {
            return; // Not relevant for other employees
        }
        
        foreach ($rosterMatrix as $dayIndex => &$dayData) {
            // Skip public holidays (they can both have weekoff)
            $dateYmd = Carbon::createFromFormat('d/m/Y', $dayData['date'])->format('Y-m-d');
            $isPublicHoliday = false;
            foreach ($this->publicHolidays as $holidayDate => $holidayName) {
                if ($holidayDate === $dateYmd) {
                    $isPublicHoliday = true;
                    break;
                }
            }
            if ($isPublicHoliday) continue;
            
            // Check if both have weekoff on same day
            $yabaseId = null;
            $surendarId = null;
            $yabaseOff = false;
            $surendarOff = false;
            
            foreach ($dayData['employees'] as $empId => $empData) {
                $empName = strtolower($empData['name']);
                if ($empName === 'yabase') {
                    $yabaseId = $empId;
                    $yabaseOff = $empData['is_weekoff'];
                } elseif ($empName === 'surendar') {
                    $surendarId = $empId;
                    $surendarOff = $empData['is_weekoff'];
                }
            }
            
            // If both have weekoff, remove one (prefer to keep Yabase's weekoff)
            if ($yabaseOff && $surendarOff && $yabaseId && $surendarId) {
                // Remove Surendar's weekoff
                $dayData['employees'][$surendarId]['is_weekoff'] = false;
                $dayData['employees'][$surendarId]['assigned'] = $this->getOriginalShift($surendarId, $rosterMatrix);
                $dayData['employees'][$surendarId]['is_covering'] = false;
            }
        }
    }
   private function wouldCreateSameWeekoffForYabaseSurendar(array &$rosterMatrix, $employee, int $dayIndex): bool
    {
        $isYabase = strtolower($employee->name) === 'yabase';
        $isSurendar = strtolower($employee->name) === 'surendar';
        
        if (!$isYabase && !$isSurendar) {
            return false; // Not relevant for other employees
        }
        
        // Find the other person (Yabase or Surendar)
        $otherPersonId = null;
        foreach ($rosterMatrix[$dayIndex]['employees'] as $empId => $empData) {
            $empName = strtolower($empData['name']);
            if ($isYabase && $empName === 'surendar') {
                $otherPersonId = $empId;
                break;
            } elseif ($isSurendar && $empName === 'yabase') {
                $otherPersonId = $empId;
                break;
            }
        }
        
        // Check if the other person already has weekoff on this day
        if ($otherPersonId && $rosterMatrix[$dayIndex]['employees'][$otherPersonId]['is_weekoff']) {
            return true;
        }
        
        return false;
    }
    
    // Helper method to get original shift
    private function getOriginalShift($empId, $rosterMatrix): string
    {
        // Find employee from any day to get their original shift
        foreach ($rosterMatrix as $dayData) {
            if (isset($dayData['employees'][$empId])) {
                $empName = strtolower($dayData['employees'][$empId]['name']);
                if ($empName === 'subalakshmi') {
                    return $this->coreShifts['day'];
                } else {
                    // Return their default shift_timing - you may need to fetch from Employee model
                    return '08:00 AM – 06:00 PM'; // Default assumption
                }
            }
        }
        return '08:00 AM – 06:00 PM';
    }


    /**
     * Enforce exactly N weekoffs per employee
     */
    private function enforceExactWeekoffCount(array &$rosterMatrix, $employee, int $targetCount): void
    {
        $currentWeekoffs = 0;
        $weekoffDays = [];
        
        foreach ($rosterMatrix as $index => $dayData) {
            if ($dayData['employees'][$employee->id]['is_weekoff']) {
                $currentWeekoffs++;
                $weekoffDays[] = $index;
            }
        }
        
        if ($currentWeekoffs > $targetCount) {
            // Remove excess weekoffs (prefer non-Sundays)
            $toRemove = $currentWeekoffs - $targetCount;
            foreach ($weekoffDays as $dayIndex) {
                if ($toRemove <= 0) break;
                if ($rosterMatrix[$dayIndex]['day'] !== 'Sunday') {
                    $rosterMatrix[$dayIndex]['employees'][$employee->id]['is_weekoff'] = false;
                    $rosterMatrix[$dayIndex]['employees'][$employee->id]['assigned'] = $this->isSubalakshmi($employee) ? $this->coreShifts['day'] : $employee->shift_timing;
                    $toRemove--;
                }
            }
        } elseif ($currentWeekoffs < $targetCount) {
            // Add weekoffs where possible
            $toAdd = $targetCount - $currentWeekoffs;
            foreach ($rosterMatrix as $index => &$dayData) {
                if ($toAdd <= 0) break;
                if (!$dayData['employees'][$employee->id]['is_weekoff'] && 
                    $dayData['day'] !== 'Sunday' && 
                    !$this->wouldCreateExcessiveConsecutiveWeekoffs($rosterMatrix, $employee->id, $index)) {
                    
                    $dayData['employees'][$employee->id]['is_weekoff'] = true;
                    $dayData['employees'][$employee->id]['assigned'] = 'WEEKOFF';
                    $toAdd--;
                }
            }
        }
    }

    /**
     * Enforce streak constraints
     */
    private function enforceStreakConstraints(array &$rosterMatrix, $employee): void
    {
        $consecutiveWork = 0;
        $consecutiveOff = 0;
        
        foreach ($rosterMatrix as $index => &$dayData) {
            $isOff = $dayData['employees'][$employee->id]['is_weekoff'];
            
            if ($isOff) {
                $consecutiveOff++;
                $consecutiveWork = 0;
                
                // Break excessive off streaks (>2)
                if ($consecutiveOff > 2) {
                    $dayData['employees'][$employee->id]['is_weekoff'] = false;
                    $dayData['employees'][$employee->id]['assigned'] = $this->isSubalakshmi($employee) ? $this->coreShifts['day'] : $employee->shift_timing;
                    $consecutiveOff = 0;
                    $consecutiveWork = 1;
                }
            } else {
                $consecutiveWork++;
                $consecutiveOff = 0;
                
                // Break excessive work streaks (>5)
                if ($consecutiveWork > 5 && $dayData['day'] !== 'Sunday') {
                    $dayData['employees'][$employee->id]['is_weekoff'] = true;
                    $dayData['employees'][$employee->id]['assigned'] = 'WEEKOFF';
                    $consecutiveWork = 0;
                    $consecutiveOff = 1;
                }
            }
        }
    }

    /**
     * Ensure at least 1 weekoff per 7-day rolling window
     */
    private function enforceWeeklyMinimum(array &$rosterMatrix, $employee): void
    {
        $daysInMonth = count($rosterMatrix);
        
        for ($start = 0; $start <= $daysInMonth - 6; $start++) {
            $hasWeekoff = false;
            
            for ($i = $start; $i < $start + 6; $i++) {
                if ($rosterMatrix[$i]['employees'][$employee->id]['is_weekoff']) {
                    $hasWeekoff = true;
                    break;
                }
            }
            
            if (!$hasWeekoff) {
                // Force a weekoff in this window (prefer middle days, avoid Sundays)
                for ($i = $start + 1; $i < $start + 6; $i++) {
                    if ($rosterMatrix[$i]['day'] !== 'Sunday' && 
                        !$rosterMatrix[$i]['employees'][$employee->id]['is_weekoff']) {
                        
                        $rosterMatrix[$i]['employees'][$employee->id]['is_weekoff'] = true;
                        $rosterMatrix[$i]['employees'][$employee->id]['assigned'] = 'WEEKOFF';
                        break;
                    }
                }
            }
        }
    }

    /**
     * Helper methods
     */
    private function isSubalakshmi($employee): bool
    {
        return $employee && strtolower($employee->name) === 'subalakshmi';
    }

    private function getBaseShift($assigned): string
    {
        $pos = strpos($assigned, ' (');
        return $pos !== false ? substr($assigned, 0, $pos) : $assigned;
    }

    /**
 * Final adjustment to ensure each employee reaches exact weekoff count
 * by adding weekoffs to days with only 1 existing weekoff.
 */
private function finalizeWeekoffsExactCount(array &$rosterMatrix, $employees, int $targetWeekoffs): void
{
    foreach ($employees as $employee) {
        // Count current weekoffs
        $currentWeekoffs = 0;
        foreach ($rosterMatrix as $dayData) {
            if ($dayData['employees'][$employee->id]['is_weekoff']) $currentWeekoffs++;
        }

        $needed = $targetWeekoffs - $currentWeekoffs;
        if ($needed <= 0) continue; // Already has enough

        // Assign remaining weekoffs on days with only 1 existing weekoff
        foreach ($rosterMatrix as $dayIndex => &$dayData) {
            if ($needed <= 0) break;

            if (!$dayData['employees'][$employee->id]['is_weekoff']) {
                // Count weekoffs on this day
                $weekoffsToday = 0;
                foreach ($dayData['employees'] as $empData) {
                    if ($empData['is_weekoff']) $weekoffsToday++;
                }

                if ($weekoffsToday === 1) {
                    // Safe to assign this employee's weekoff
                    $dayData['employees'][$employee->id]['is_weekoff'] = true;
                    $dayData['employees'][$employee->id]['assigned'] = 'WEEKOFF';
                    $dayData['employees'][$employee->id]['is_covering'] = false;
                    $needed--;
                }
            }
        }
    }
}


    /**
     * Save roster to database
     */
    // public function saveRoster(array $rosterData): Roster
    // {
    //     $roster = Roster::create([
    //         'roster_date' => Carbon::createFromDate($rosterData['year'], $rosterData['month'], 1),
    //         'month' => $rosterData['month'],
    //         'year' => $rosterData['year'],
    //         'schedule_data' => $rosterData['roster_matrix']
    //     ]);

    //     foreach ($rosterData['roster_matrix'] as $dayData) {
    //         $workDate = Carbon::createFromFormat('d/m/Y', $dayData['date']);
            
    //         foreach ($dayData['employees'] as $empId => $empData) {
    //             RosterEntry::create([
    //                 'roster_id' => $roster->id,
    //                 'employee_id' => $empId,
    //                 'work_date' => $workDate,
    //                 'day_name' => $dayData['day'],
    //                 'assigned_shift' => $empData['assigned'],
    //                 'is_weekoff' => $empData['is_weekoff'],
    //                 'is_covering' => $empData['is_covering']
    //             ]);
    //         }
    //     }

    //     return $roster;
    // }
}
