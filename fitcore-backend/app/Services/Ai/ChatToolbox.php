<?php

namespace App\Services\Ai;

use App\Models\Member;
use App\Services\Ai\Tools\GetClassSchedule;
use App\Services\Ai\Tools\GetExerciseGuide;
use App\Services\Ai\Tools\GetGymInfo;
use App\Services\Ai\Tools\GetNutritionPlan;
use App\Services\Ai\Tools\GetOverview;
use App\Services\Ai\Tools\GetWorkoutPlan;

/**
 * Bộ công cụ chỉ đọc của trợ lý chat. Là nơi duy nhất quyết định công cụ nào tồn tại;
 * nhà cung cấp AI và các câu trả lời nhanh đều đi qua đây nên không thể đọc dữ liệu ngoài phạm vi này.
 */
class ChatToolbox
{
    /** @var array<string, ChatTool> */
    private array $tools = [];

    public function __construct(
        GetOverview $overview,
        GetWorkoutPlan $workoutPlan,
        GetNutritionPlan $nutritionPlan,
        GetClassSchedule $classSchedule,
        GetExerciseGuide $exerciseGuide,
        GetGymInfo $gymInfo,
    ) {
        foreach ([$overview, $workoutPlan, $nutritionPlan, $classSchedule, $exerciseGuide, $gymInfo] as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    /**
     * Khai báo công cụ gửi cho mô hình (độc lập với nhà cung cấp).
     *
     * @return list<array{name: string, description: string, parameters: array}>
     */
    public function declarations(): array
    {
        return array_values(array_map(fn (ChatTool $tool) => $tool->declaration(), $this->tools));
    }

    /**
     * Chạy một công cụ cho hội viên $member. Tên công cụ do mô hình sinh nên có thể không tồn tại.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function run(string $name, array $input, Member $member): array
    {
        $tool = $this->tools[$name] ?? null;

        if ($tool === null) {
            return ['error' => "Không có công cụ tên \"{$name}\"."];
        }

        return $tool->run($member, $input);
    }

    /**
     * Thẻ hiển thị rút từ kết quả của một công cụ.
     *
     * @param  array<string, mixed>  $result
     * @return list<array<string, mixed>>
     */
    public function cards(string $name, array $result): array
    {
        return isset($this->tools[$name]) ? $this->tools[$name]->cards($result) : [];
    }
}
