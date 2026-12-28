<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsPtSessions;
use App\Http\Controllers\Controller;
use App\Http\Resources\PtSessionResource;
use App\Models\Member;
use App\Models\PtSessionRecord;
use App\Services\PtSessionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Dùng chung cho Admin và huấn luyện viên; Policy quyết định ai được làm gì với hội viên nào. */
class PtSessionController extends Controller
{
    use ListsPtSessions;

    public function __construct(private PtSessionService $sessions) {}

    public function index(Member $member): AnonymousResourceCollection
    {
        Gate::authorize('view', [PtSessionRecord::class, $member]);

        return $this->ptHistory($member);
    }

    /** Trả 201 khi trừ buổi mới, 200 khi yêu cầu được gửi lại. */
    public function store(Request $request, Member $member): PtSessionResource
    {
        Gate::authorize('record', [PtSessionRecord::class, $member]);

        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'alpha_dash:ascii', 'min:16', 'max:64'],
            'note' => ['nullable', 'string', 'max:255'],
        ], attributes: ['idempotency_key' => 'mã yêu cầu', 'note' => 'ghi chú']);

        $record = $this->sessions->record($member, $request->user(), $data['idempotency_key'], $data['note'] ?? null);

        return new PtSessionResource($record->load(self::PT_RELATIONS));
    }

    public function void(Request $request, PtSessionRecord $record): PtSessionResource
    {
        Gate::authorize('void', $record);

        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:255']],
            attributes: ['reason' => 'lý do hoàn buổi'],
        );

        return new PtSessionResource($this->sessions->void($record, $data['reason'], $request->user())->load(self::PT_RELATIONS));
    }
}
