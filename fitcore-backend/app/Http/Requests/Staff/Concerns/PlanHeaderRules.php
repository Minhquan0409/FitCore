<?php

namespace App\Http\Requests\Staff\Concerns;

/** Phần đầu chung của kế hoạch tập luyện và dinh dưỡng. */
trait PlanHeaderRules
{
    /** @return array<string, array<int, mixed>> */
    private function headerRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'goal' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /** @return array<string, string> */
    private function headerAttributes(): array
    {
        return ['title' => 'tên kế hoạch', 'goal' => 'mục tiêu', 'start_date' => 'ngày bắt đầu', 'end_date' => 'ngày kết thúc'];
    }

    /** @return array<string, mixed> */
    public function planAttributes(): array
    {
        return $this->safe()->only(['title', 'goal', 'start_date', 'end_date']);
    }
}
