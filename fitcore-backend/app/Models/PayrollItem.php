<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'payroll_id', 'trainer_id', 'work_days', 'late_days', 'absent_days', 'base_salary', 'salary_by_days', 'allowance',
    'pt_count', 'pt_amount', 'class_count', 'teaching_amount', 'on_time_count', 'on_time_amount', 'attendance_bonus',
    'deduction_amount', 'total',
])]
class PayrollItem extends Model
{
    protected function casts(): array
    {
        return [
            'work_days' => 'integer',
            'late_days' => 'integer',
            'absent_days' => 'integer',
        ];
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class);
    }
}
