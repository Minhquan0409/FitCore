<?php

namespace App\Models;

use App\Enums\PayrollStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['month', 'standard_days', 'status', 'created_by'])]
class Payroll extends Model
{
    protected function casts(): array
    {
        return [
            'standard_days' => 'integer',
            'status' => PayrollStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isDraft(): bool
    {
        return $this->status === PayrollStatus::Draft;
    }

    public function startsAt(): CarbonInterface
    {
        return Carbon::createFromFormat('!Y-m', $this->month);
    }

    public function endsAt(): CarbonInterface
    {
        return $this->startsAt()->endOfMonth();
    }

    public function label(): string
    {
        return $this->startsAt()->format('m/Y');
    }
}
