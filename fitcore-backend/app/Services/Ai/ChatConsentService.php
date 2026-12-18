<?php

namespace App\Services\Ai;

use App\Models\Member;
use Illuminate\Support\Facades\DB;

/**
 * Sự đồng ý của hội viên cho việc gửi dữ liệu tập luyện (dữ liệu sức khỏe) tới dịch vụ AI.
 * Rút lại đồng ý thì xóa luôn lịch sử hội thoại đã lưu.
 */
class ChatConsentService
{
    /** Ghi nhận đồng ý; đã đồng ý rồi thì giữ nguyên thời điểm đầu tiên. */
    public function give(Member $member): void
    {
        if ($member->ai_consent_at === null) {
            $member->forceFill(['ai_consent_at' => now()])->save();
        }
    }

    public function withdraw(Member $member): void
    {
        DB::transaction(function () use ($member) {
            $member->forceFill(['ai_consent_at' => null])->save();
            $member->chatTurns()->delete();
        });
    }
}
