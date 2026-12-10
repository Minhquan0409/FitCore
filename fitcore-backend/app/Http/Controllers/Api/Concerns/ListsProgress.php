<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Http\Resources\ProgressRecordResource;
use App\Models\Member;
use App\Models\ProgressRecord;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Lịch sử số đo, dữ liệu biểu đồ và tóm tắt của một hội viên; dùng chung cho nhân viên và chính hội viên. */
trait ListsProgress
{
    /** Số điểm tối đa trên biểu đồ. */
    private const CHART_POINTS = 60;

    private function progressHistory(Member $member): AnonymousResourceCollection
    {
        $records = $member->progressRecords()->with('recorder')->latest('recorded_on')->latest('id')->paginate(10);

        $recent = $member->progressRecords()
            ->latest('recorded_on')->latest('id')->limit(self::CHART_POINTS)->get()->reverse()->values();

        return ProgressRecordResource::collection($records)->additional([
            'chart' => $recent->map(fn (ProgressRecord $record) => [
                'recorded_on' => $record->recorded_on->toDateString(),
                ...(new ProgressRecordResource($record))->measures(),
            ]),
            'summary' => $this->progressSummary($member),
        ]);
    }

    /** Số lần đo và thay đổi cân nặng giữa lần đo đầu và lần đo mới nhất có cân nặng. */
    private function progressSummary(Member $member): array
    {
        $weighed = fn () => $member->progressRecords()->whereNotNull('weight_kg');
        $first = $weighed()->oldest('recorded_on')->oldest('id')->value('weight_kg');
        $latest = $weighed()->latest('recorded_on')->latest('id')->value('weight_kg');

        return [
            'count' => $member->progressRecords()->count(),
            'first_weight_kg' => $first === null ? null : (float) $first,
            'latest_weight_kg' => $latest === null ? null : (float) $latest,
            'weight_change_kg' => $first === null ? null : round((float) $latest - (float) $first, 2),
        ];
    }
}
