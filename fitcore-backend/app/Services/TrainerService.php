<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Trainer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TrainerService
{
    private const ACCOUNT_FIELDS = ['name', 'email', 'phone', 'password'];

    private const PROFILE_FIELDS = ['specialization', 'experience_years', 'bio'];

    public function __construct(private AccountService $accounts, private ActivityLogger $activity) {}

    public function create(array $data): Trainer
    {
        return DB::transaction(function () use ($data) {
            $user = $this->accounts->create(Arr::only($data, self::ACCOUNT_FIELDS), Role::Trainer);

            $trainer = $user->trainer()->create([
                ...$this->profile($data),
                // Đặt rõ để bản ghi trả về đúng giá trị, không chờ mặc định của database.
                'experience_years' => $data['experience_years'] ?? 0,
                'trainer_code' => 'TMP'.Str::random(16),
            ]);

            $trainer->update(['trainer_code' => sprintf('PT%06d', $trainer->id)]);

            return $trainer;
        });
    }

    public function update(Trainer $trainer, array $data): Trainer
    {
        return DB::transaction(function () use ($trainer, $data) {
            $this->accounts->update($trainer->user, Arr::only($data, self::ACCOUNT_FIELDS));
            $trainer->fill($this->profile($data));
            $changes = $this->activity->diff($trainer, self::PROFILE_FIELDS);
            $trainer->save();

            if ($changes) {
                $this->activity->record('trainer.updated', $trainer, $changes);
            }

            return $trainer;
        });
    }

    private function profile(array $data): array
    {
        $profile = Arr::only($data, self::PROFILE_FIELDS);

        if (array_key_exists('experience_years', $profile)) {
            $profile['experience_years'] ??= 0;
        }

        return $profile;
    }
}
