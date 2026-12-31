<?php

namespace Database\Seeders;

use App\Models\DeductionType;
use App\Models\LeaveType;
use App\Models\PayrollRule;
use App\Models\Shift;
use Illuminate\Database\Seeder;

/** Starting values for HR: examples to edit, not legal advice. Adds what is missing and never changes what is there. */
class HrSetupSeeder extends Seeder
{
    public function run(): void
    {
        if (Shift::query()->doesntExist()) {
            $shift = Shift::create(['name' => 'General', 'start_time' => '09:00', 'end_time' => '17:00']);
            PayrollRule::firstOrCreate(['scope' => 'company', 'scope_id' => 0, 'rule' => 'shift_id'], ['value' => (string) $shift->id]);
        }
        if (DeductionType::query()->doesntExist()) {
            foreach ([['Not wearing uniform', 'fixed', '200'], ['Damaged goods', 'fixed', '1000'], ['Left without permission', 'days', '0.5']] as [$name, $basis, $value]) {
                DeductionType::create(['name' => $name, 'basis' => $basis, 'default_value' => $value]);
            }
        }
        if (LeaveType::query()->doesntExist()) {
            foreach ([['Annual leave', true, 14], ['Casual leave', true, 10], ['Sick leave', true, 8], ['Unpaid leave', false, 0]] as [$name, $paid, $days]) {
                LeaveType::create(['name' => $name, 'is_paid' => $paid, 'yearly_days' => $days]);
            }
        }
    }
}
