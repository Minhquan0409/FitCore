<?php

namespace App\Models;

use App\Enums\Gender;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['user_id', 'member_code', 'gender', 'date_of_birth', 'address', 'emergency_contact', 'joined_at'])]
class Member extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'date_of_birth' => 'date',
            'joined_at' => 'date',
            'ai_consent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trainerAssignments(): HasMany
    {
        return $this->hasMany(TrainerAssignment::class);
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(TrainerAssignment::class)->whereNull('ended_at');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function ptRecords(): HasMany
    {
        return $this->hasMany(PtSessionRecord::class);
    }

    public function ptAppointments(): HasMany
    {
        return $this->hasMany(PtAppointment::class);
    }

    public function ptSchedules(): HasMany
    {
        return $this->hasMany(PtSchedule::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function workoutPlans(): HasMany
    {
        return $this->hasMany(WorkoutPlan::class);
    }

    public function nutritionPlans(): HasMany
    {
        return $this->hasMany(NutritionPlan::class);
    }

    public function progressRecords(): HasMany
    {
        return $this->hasMany(ProgressRecord::class);
    }

    public function classBookings(): HasMany
    {
        return $this->hasMany(ClassBooking::class);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    public function chatTurns(): HasMany
    {
        return $this->hasMany(ChatTurn::class);
    }
}
