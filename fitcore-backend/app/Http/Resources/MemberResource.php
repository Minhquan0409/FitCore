<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\Member;
use App\Models\TrainerAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn user và currentAssignment.trainer.user.
 *
 * @mixin Member
 */
class MemberResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        $trainer = $this->currentAssignment?->trainer;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'member_code' => $this->member_code,
            'name' => $this->user->name,
            'email' => $this->user->email,
            'phone' => $this->user->phone,
            'status' => $this->option($this->user->status),
            'gender' => $this->option($this->gender),
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'address' => $this->address,
            'emergency_contact' => $this->emergency_contact,
            'joined_at' => $this->joined_at->toDateString(),
            'trainer' => $trainer ? [
                'id' => $trainer->id,
                'name' => $trainer->user->name,
                'trainer_code' => $trainer->trainer_code,
            ] : null,
            'assignments' => $this->whenLoaded('trainerAssignments', fn () => $this->trainerAssignments->map(
                fn (TrainerAssignment $assignment) => [
                    'id' => $assignment->id,
                    'trainer_name' => $assignment->trainer->user->name,
                    'trainer_code' => $assignment->trainer->trainer_code,
                    'assigned_by' => $assignment->assigner->name,
                    'started_at' => $assignment->started_at->toIso8601String(),
                    'ended_at' => $assignment->ended_at?->toIso8601String(),
                ],
            )),
        ];
    }
}
