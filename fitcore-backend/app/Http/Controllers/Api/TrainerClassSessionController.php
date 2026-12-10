<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\QueriesClassSessions;
use App\Http\Controllers\Controller;
use App\Http\Resources\ClassSessionResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Lịch buổi học của chính huấn luyện viên đang đăng nhập. */
class TrainerClassSessionController extends Controller
{
    use QueriesClassSessions;

    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $trainer = $request->user()->trainer ?? abort(404);
        $filters = $request->validate($this->rangeRules());

        return ClassSessionResource::collection(
            $this->inRange($this->sessionQuery()->where('trainer_id', $trainer->id), $filters)
                ->orderBy('starts_at')
                ->paginate(10)
                ->withQueryString(),
        );
    }
}
