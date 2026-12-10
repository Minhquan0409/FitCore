<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\ClassSession;
use App\Models\Exercise;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Dữ liệu demo cho môi trường phát triển. Chạy lại nhiều lần không tạo bản ghi trùng.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Không được nạp dữ liệu demo vào môi trường production.');
        }

        $admin = $this->account('admin@fitcore.test', 'Quản trị FitCore', Role::Admin);
        $trainerUser = $this->account('trainer@fitcore.test', 'Huấn luyện viên Demo', Role::Trainer);
        $memberUser = $this->account('member@fitcore.test', 'Hội viên Demo', Role::Member);

        $trainer = Trainer::firstOrCreate(
            ['user_id' => $trainerUser->id],
            ['trainer_code' => 'PT000001', 'specialization' => 'Strength', 'experience_years' => 5],
        );
        $member = Member::firstOrCreate(
            ['user_id' => $memberUser->id],
            ['member_code' => 'HV000001', 'joined_at' => today()],
        );

        if (! $member->currentAssignment()->exists()) {
            TrainerAssignment::create([
                'trainer_id' => $trainer->id,
                'member_id' => $member->id,
                'assigned_by' => $admin->id,
                'started_at' => now(),
            ]);
        }

        foreach (['Squat' => 'Chân', 'Bench Press' => 'Ngực', 'Deadlift' => 'Lưng', 'Plank' => 'Bụng'] as $name => $group) {
            Exercise::firstOrCreate(['name' => $name], ['muscle_group' => $group]);
        }

        $this->call(PlanCatalogSeeder::class);
        $this->seedClassSessions($trainer);
    }

    /** Mỗi bộ môn một buổi mỗi ngày trong 7 ngày tới, lệch giờ nhau để huấn luyện viên không trùng lịch. */
    private function seedClassSessions(Trainer $trainer): void
    {
        foreach (GymClass::query()->orderBy('id')->get() as $index => $class) {
            for ($day = 1; $day <= 7; $day++) {
                $startsAt = today()->addDays($day)->setTime(17 + $index, 0);

                ClassSession::firstOrCreate(
                    ['gym_class_id' => $class->id, 'starts_at' => $startsAt],
                    ['trainer_id' => $trainer->id, 'ends_at' => $startsAt->copy()->addHour(), 'room' => 'Phòng '.($index + 1), 'capacity' => 15],
                );
            }
        }
    }

    private function account(string $email, string $name, Role $role): User
    {
        $user = User::firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->forceFill([
                'name' => $name,
                'password' => env('SEED_PASSWORD', 'password'),
                'role' => $role,
                'status' => AccountStatus::Active,
            ])->save();
        }

        return $user;
    }
}
