<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PtAppointmentResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Lịch hẹn PT của chính hội viên đang đăng nhập, mới nhất trước; chỉ xem. */
class MyPtAppointmentController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $member = $request->user()->member;
        abort_if($member === null, 404);

        return PtAppointmentResource::collection($member->ptAppointments()
            ->with(['member.user', 'trainer.user', 'record'])
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(10));
    }
}
