<?php

namespace Database\Seeders;

use App\Enums\PlanCategory;
use App\Models\GymClass;
use App\Models\MembershipPlan;
use Illuminate\Database\Seeder;

/**
 * Danh mục gói Gym, PT, Combo và lớp bộ môn với giá mẫu. Chỉ thêm mã chưa có:
 * gói Admin đã sửa giá không bị ghi đè.
 */
class PlanCatalogSeeder extends Seeder
{
    public function run(): void
    {
        // [mã, tên, loại, số ngày, số buổi PT, giá, quyền lợi, bộ môn]
        $plans = [
            ['GYM01', 'Gym 1 tháng', PlanCategory::Gym, 30, null, 500000, 'Tập gym 30 ngày'],
            ['GYM03', 'Gym 3 tháng', PlanCategory::Gym, 90, null, 1350000, 'Tập gym 90 ngày'],
            ['GYM06', 'Gym 6 tháng', PlanCategory::Gym, 180, null, 2500000, 'Tập gym 180 ngày'],
            ['GYM12', 'Gym 12 tháng', PlanCategory::Gym, 365, null, 4800000, 'Tập gym 365 ngày'],
            ['PT15', 'PT 15 buổi', PlanCategory::Pt, 45, 15, 1500000, '15 buổi tập cùng huấn luyện viên'],
            ['PT30', 'PT 30 buổi', PlanCategory::Pt, 90, 30, 2800000, '30 buổi tập cùng huấn luyện viên'],
            ['PT60', 'PT 60 buổi', PlanCategory::Pt, 180, 60, 5200000, '60 buổi tập cùng huấn luyện viên'],
            ['PT90', 'PT 90 buổi', PlanCategory::Pt, 270, 90, 7500000, '90 buổi tập cùng huấn luyện viên'],
            ['COMBO01', 'Combo Basic', PlanCategory::Combo, 45, 15, 1800000, 'Gym 45 ngày + 15 buổi PT'],
            ['COMBO02', 'Combo Standard', PlanCategory::Combo, 90, 30, 3750000, 'Gym 3 tháng + 30 buổi PT'],
            ['COMBO03', 'Combo Premium', PlanCategory::Combo, 180, 60, 6900000, 'Gym 6 tháng + 60 buổi PT'],
            ['COMBO04', 'Combo VIP', PlanCategory::Combo, 365, 90, 11000000, 'Gym 12 tháng + 90 buổi PT'],
            ['YOGA01', 'Yoga 1 tháng', PlanCategory::GymClass, 30, null, 600000, 'Tham gia lớp Yoga 30 ngày', 'Yoga cơ bản'],
            ['ZUMBA01', 'Zumba 1 tháng', PlanCategory::GymClass, 30, null, 500000, 'Tham gia lớp Zumba 30 ngày', 'Zumba'],
            ['KICK01', 'Kickboxing 1 tháng', PlanCategory::GymClass, 30, null, 700000, 'Tham gia lớp Kickboxing 30 ngày', 'Kickboxing'],
        ];

        foreach ($plans as $plan) {
            [$code, $name, $category, $days, $sessions, $price, $benefits] = $plan;

            MembershipPlan::firstOrCreate(['code' => $code], [
                'name' => $name,
                'category' => $category,
                'duration_days' => $days,
                'pt_sessions' => $sessions,
                'gym_class_id' => isset($plan[7]) ? $this->gymClass($plan[7])->id : null,
                'price' => $price,
                'benefits' => $benefits,
            ]);
        }
    }

    private function gymClass(string $name): GymClass
    {
        [$fee, $bonus] = config('payroll.class_rates')[$name] ?? [null, null];

        return GymClass::firstOrCreate(['name' => $name], ['teaching_fee' => $fee, 'on_time_bonus' => $bonus]);
    }
}
