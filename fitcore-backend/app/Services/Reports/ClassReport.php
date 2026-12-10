<?php

namespace App\Services\Reports;

use App\Models\GymClass;
use Illuminate\Support\Facades\DB;

/**
 * Đăng ký lớp theo bộ môn: số buổi, sức chứa, chỗ đã đặt và tỷ lệ lấp đầy của các buổi còn hiệu lực
 * có giờ bắt đầu trong khoảng. Chỗ hội viên đã hủy chỉ đếm ở các buổi còn hiệu lực
 * (buổi bị hủy kéo theo hủy hàng loạt nên không phản ánh hành vi hội viên).
 */
class ClassReport
{
    public function build(DateRange $range): array
    {
        $sessions = DB::table('class_sessions')
            ->whereBetween('starts_at', [$range->from, $range->to])
            ->selectRaw("gym_class_id, SUM(status = 'scheduled') AS scheduled, SUM(status = 'cancelled') AS cancelled, COALESCE(SUM(CASE WHEN status = 'scheduled' THEN capacity END), 0) AS capacity")
            ->groupBy('gym_class_id')->get()->keyBy('gym_class_id');

        $bookings = DB::table('class_bookings')
            ->join('class_sessions', 'class_sessions.id', '=', 'class_bookings.class_session_id')
            ->where('class_sessions.status', 'scheduled')
            ->whereBetween('class_sessions.starts_at', [$range->from, $range->to])
            ->selectRaw("class_sessions.gym_class_id AS gym_class_id, SUM(class_bookings.status = 'booked') AS booked, SUM(class_bookings.status = 'cancelled') AS cancelled")
            ->groupBy('class_sessions.gym_class_id')->get()->keyBy('gym_class_id');

        $rows = GymClass::query()->orderBy('name')->get(['id', 'name'])->map(function (GymClass $class) use ($sessions, $bookings) {
            $session = $sessions->get($class->id);
            $booking = $bookings->get($class->id);
            $capacity = (int) ($session->capacity ?? 0);
            $booked = (int) ($booking->booked ?? 0);

            return [
                'id' => $class->id,
                'name' => $class->name,
                'sessions' => (int) ($session->scheduled ?? 0),
                'cancelled_sessions' => (int) ($session->cancelled ?? 0),
                'capacity' => $capacity,
                'booked' => $booked,
                'cancelled_bookings' => (int) ($booking->cancelled ?? 0),
                'fill_rate' => $capacity > 0 ? round($booked / $capacity * 100, 1) : null,
            ];
        });

        $capacity = $rows->sum('capacity');
        $booked = $rows->sum('booked');

        return [
            'totals' => [
                'sessions' => $rows->sum('sessions'),
                'cancelled_sessions' => $rows->sum('cancelled_sessions'),
                'capacity' => $capacity,
                'booked' => $booked,
                'cancelled_bookings' => $rows->sum('cancelled_bookings'),
                'fill_rate' => $capacity > 0 ? round($booked / $capacity * 100, 1) : null,
            ],
            'classes' => $rows->all(),
        ];
    }
}
