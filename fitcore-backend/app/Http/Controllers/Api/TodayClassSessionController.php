<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Http\Controllers\Api\Concerns\QueriesClassSessions;
use App\Http\Controllers\Controller;
use App\Http\Resources\ClassSessionResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Buổi học hôm nay theo vai trò, gồm cả buổi đang diễn ra và đã kết thúc: Admin thấy mọi
 * buổi, huấn luyện viên thấy buổi mình dạy, hội viên thấy buổi mình đã đặt chỗ.
 * "Hôm nay" tính theo múi giờ ứng dụng, không theo đồng hồ của trình duyệt.
 */
class TodayClassSessionController extends Controller
{
    use QueriesClassSessions;

    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $today = today()->toDateString();
        $query = $this->inRange($this->sessionQuery(), ['from' => $today, 'to' => $today]);

        match ($user->role) {
            Role::Admin => null,
            Role::Trainer => $query->where('trainer_id', ($user->trainer ?? abort(404))->id),
            Role::Member => $this->bookedBy($query, ($user->member ?? abort(404))->id),
        };

        // Số buổi trong một ngày có giới hạn nên không phân trang.
        return ClassSessionResource::collection($query->orderBy('starts_at')->orderBy('id')->get())
            ->additional(['date' => $today]);
    }

    private function bookedBy($query, int $memberId): void
    {
        $query->whereHas('bookings', fn ($query) => $query->where('member_id', $memberId)->where('status', BookingStatus::Booked));
    }
}
