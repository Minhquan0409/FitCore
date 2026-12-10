<?php

namespace App\Services\Reports;

use App\Enums\AttendanceState;
use App\Models\Attendance;
use Illuminate\Support\Facades\DB;

/** Thống kê lượt vào tập theo thời gian, giờ cao điểm và hội viên đến nhiều nhất. */
class AttendanceReport
{
    private const TOP_MEMBERS = 5;

    public function build(DateRange $range, string $group): array
    {
        $visits = fn () => Attendance::query()->whereBetween('checked_in_at', [$range->from, $range->to]);
        $totals = $visits()->selectRaw('COUNT(*) AS visits, COUNT(DISTINCT member_id) AS members, AVG(TIMESTAMPDIFF(MINUTE, checked_in_at, checked_out_at)) AS minutes')->first();

        return [
            'group' => $group,
            'visits' => (int) $totals->visits,
            'unique_members' => (int) $totals->members,
            'average_per_day' => round($totals->visits / $range->days(), 1),
            'average_minutes' => $totals->minutes === null ? null : (int) round($totals->minutes),
            'forgotten_check_outs' => $visits()->inState(AttendanceState::Forgotten)->count(),
            'series' => $this->series($range, $group),
            'by_hour' => $this->byHour($visits()),
            'top_members' => $this->topMembers($range),
        ];
    }

    /** Lượt check-in theo ngày, cho Dashboard và báo cáo. */
    public function series(DateRange $range, string $group): array
    {
        $bucket = DateRange::sqlBucket('checked_in_at', $group);
        $counts = Attendance::query()->whereBetween('checked_in_at', [$range->from, $range->to])
            ->selectRaw("{$bucket} AS bucket, COUNT(*) AS total")->groupBy('bucket')->pluck('total', 'bucket');

        return $range->fill($group, $counts, 'visits');
    }

    /** Chỉ các giờ trong khung mở cửa hoặc có dữ liệu. */
    private function byHour($visits): array
    {
        $counts = $visits->selectRaw('HOUR(checked_in_at) AS hour, COUNT(*) AS total')->groupBy('hour')->pluck('total', 'hour');
        $opens = (int) substr(config('gym.opens_at'), 0, 2);
        $closes = (int) ceil((int) substr(config('gym.closes_at'), 0, 2) + (int) substr(config('gym.closes_at'), 3, 2) / 60);

        return collect(range(0, 23))
            ->filter(fn (int $hour) => ($hour >= $opens && $hour < $closes) || ($counts[$hour] ?? 0) > 0)
            ->map(fn (int $hour) => ['hour' => $hour, 'visits' => (int) ($counts[$hour] ?? 0)])
            ->values()->all();
    }

    private function topMembers(DateRange $range): array
    {
        return DB::table('attendances')
            ->join('members', 'members.id', '=', 'attendances.member_id')
            ->join('users', 'users.id', '=', 'members.user_id')
            ->whereBetween('attendances.checked_in_at', [$range->from, $range->to])
            ->selectRaw('members.id, members.member_code, users.name, COUNT(*) AS visits')
            ->groupBy('members.id', 'members.member_code', 'users.name')
            ->orderByDesc('visits')->orderBy('members.id')->limit(self::TOP_MEMBERS)->get()
            ->map(fn ($row) => ['id' => $row->id, 'member_code' => $row->member_code, 'name' => $row->name, 'visits' => (int) $row->visits])->all();
    }
}
