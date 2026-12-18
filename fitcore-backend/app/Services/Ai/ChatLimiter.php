<?php

namespace App\Services\Ai;

use App\Models\Member;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Hạn mức cho các câu hỏi gọi tới dịch vụ AI: mỗi hội viên và toàn hệ thống, theo phút và theo ngày.
 * Gói miễn phí của Google có hạn mức cứng, nên hệ thống tự chặn trước khi chạm trần để một người
 * không làm hết lượt của mọi người. Bộ đếm nằm trong cache, không phụ thuộc lịch sử hội thoại
 * (xóa lịch sử không làm hội viên có thêm lượt).
 */
class ChatLimiter
{
    /**
     * Kiểm tra rồi trừ một lượt ở cả bốn hạn mức; chỉ trừ khi cả bốn đều còn chỗ.
     *
     * @throws ChatException
     */
    public function consume(Member $member): void
    {
        $limits = config('ai.chat.limits');
        $day = now()->format('Ymd');

        $buckets = [
            [$this->key("member:{$member->id}:minute"), $limits['member_per_minute'], 60, ChatException::memberLimit('trong một phút')],
            [$this->key("member:{$member->id}:day:{$day}"), $limits['member_per_day'], $this->secondsLeftToday(), ChatException::memberLimit('trong hôm nay')],
            [$this->key('global:minute'), $limits['global_per_minute'], 60, ChatException::busy()],
            [$this->key("global:day:{$day}"), $limits['global_per_day'], $this->secondsLeftToday(), ChatException::busy()],
        ];

        foreach ($buckets as [$key, $max, , $exception]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw $exception;
            }
        }

        foreach ($buckets as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    private function key(string $name): string
    {
        return "ai-chat:{$name}";
    }

    private function secondsLeftToday(): int
    {
        return max(1, (int) ceil(now()->diffInSeconds(now()->endOfDay(), true)) + 1);
    }
}
