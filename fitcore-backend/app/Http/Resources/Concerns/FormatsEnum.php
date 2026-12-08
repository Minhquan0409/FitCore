<?php

namespace App\Http\Resources\Concerns;

trait FormatsEnum
{
    /** Giá trị, nhãn và màu của một enum, để frontend không lặp lại định nghĩa. */
    protected function option($case): ?array
    {
        return $case ? ['value' => $case->value, 'label' => $case->label(), 'color' => $case->color()] : null;
    }
}
