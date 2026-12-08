<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\Exercise;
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
