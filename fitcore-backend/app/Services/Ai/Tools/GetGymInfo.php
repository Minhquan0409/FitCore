<?php

namespace App\Services\Ai\Tools;

use App\Models\Member;
use App\Models\MembershipPlan;
use App\Services\Ai\ChatTool;
use App\Services\HomePageService;

/** Thông tin giới thiệu phòng gym: cùng nguồn dữ liệu công khai với Trang chủ. */
class GetGymInfo extends ChatTool
{
    public function __construct(private HomePageService $home) {}

    public function name(): string
    {
        return 'get_gym_info';
    }

    public function description(): string
    {
        return 'Thông tin phòng gym: tên, địa chỉ, số điện thoại, giờ mở cửa, hạn hủy chỗ học, bảng giá các gói tập đang bán và các bộ môn đang có.';
    }

    public function parameters(): array
    {
        return $this->schema();
    }

    public function run(Member $member, array $input): array
    {
        return [
            'gym' => [
                'name' => config('gym.name'),
                'address' => config('gym.address'),
                'phone' => config('gym.phone'),
                'opens_at' => config('gym.opens_at'),
                'closes_at' => config('gym.closes_at'),
                'cancel_class_before_hours' => config('gym.cancel_before_hours'),
            ],
            'plans' => $this->home->plans()->map(fn (MembershipPlan $plan) => [
                'name' => $plan->name,
                'category' => $plan->category->label(),
                'duration_days' => $plan->duration_days,
                'pt_sessions' => $plan->pt_sessions,
                'gym_class' => $plan->gymClass?->name,
                'price_vnd' => (int) $plan->price,
                'benefits' => $plan->benefits,
                'description' => $plan->description,
            ])->all(),
            'classes' => $this->home->gymClasses()->map(fn ($class) => [
                'name' => $class->name,
                'description' => $class->description,
            ])->all(),
        ];
    }
}
