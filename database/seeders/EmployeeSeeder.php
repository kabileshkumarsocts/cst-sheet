<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Employee;

class EmployeeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $employees = [
            [
                'name' => 'Subalakshmi',
                'shift_timing' => '08:00 AM – 06:00 PM',
                'is_active' => true,
                'is_fixed' => true
            ],
            [
                'name' => 'Nethaji',
                'shift_timing' => '12:00 PM – 10:00 PM',
                'is_active' => true,
                'is_fixed' => false
            ],
            [
                'name' => 'Yabase',
                'shift_timing' => '06:00 PM – 04:00 AM',
                'is_active' => true,
                'is_fixed' => false
            ],
            [
                'name' => 'Shanmugaraj',
                'shift_timing' => '10:00 PM – 08:00 AM',
                'is_active' => true,
                'is_fixed' => false
            ],
            [
                'name' => 'Surendar',
                'shift_timing' => '06:00 PM – 04:00 AM',
                'is_active' => true,
                'is_fixed' => false
            ]
        ];

        foreach ($employees as $employee) {
            Employee::create($employee);
        }
    }
}
