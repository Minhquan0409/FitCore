<?php

namespace App\Services\Reports;

use App\Models\PtSessionRecord;
use App\Models\Trainer;
use Illuminate\Support\Facades\DB;

/** Hoạt động huấn luyện viên: hội viên phụ trách, buổi PT đã ghi và buổi lớp đã lên lịch trong khoảng. */
class TrainerReport
{
    public function build(DateRange $range): array
    {
        $pt = PtSessionRecord::query()->attended()
            ->whereNull('voided_at')->whereBetween('performed_at', [$range->from, $range->to])
            ->selectRaw('trainer_id, COUNT(*) AS total')->groupBy('trainer_id')->pluck('total', 'trainer_id');

        $sessions = DB::table('class_sessions')
            ->where('status', 'scheduled')->whereBetween('starts_at', [$range->from, $range->to])
            ->selectRaw('trainer_id, COUNT(*) AS sessions, SUM(capacity) AS capacity')->groupBy('trainer_id')->get()->keyBy('trainer_id');

        $booked = DB::table('class_bookings')
            ->join('class_sessions', 'class_sessions.id', '=', 'class_bookings.class_session_id')
            ->where('class_sessions.status', 'scheduled')->where('class_bookings.status', 'booked')
            ->whereBetween('class_sessions.starts_at', [$range->from, $range->to])
            ->selectRaw('class_sessions.trainer_id AS trainer_id, COUNT(*) AS total')->groupBy('class_sessions.trainer_id')->pluck('total', 'trainer_id');

        return Trainer::query()->with('user:id,name,status')->withCount('currentAssignments')->orderBy('trainer_code')->get()
            ->map(function (Trainer $trainer) use ($pt, $sessions, $booked) {
                $classes = $sessions->get($trainer->id);
                $capacity = (int) ($classes->capacity ?? 0);

                return [
                    'id' => $trainer->id,
                    'name' => $trainer->user->name,
                    'trainer_code' => $trainer->trainer_code,
                    'active' => $trainer->user->isActive(),
                    'members' => $trainer->current_assignments_count,
                    'pt_sessions' => (int) ($pt[$trainer->id] ?? 0),
                    'class_sessions' => (int) ($classes->sessions ?? 0),
                    'class_booked' => (int) ($booked[$trainer->id] ?? 0),
                    'fill_rate' => $capacity > 0 ? round(($booked[$trainer->id] ?? 0) / $capacity * 100, 1) : null,
                ];
            })->all();
    }
}
