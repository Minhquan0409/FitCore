<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SubscriptionActiveTest extends TestCase
{
    use RefreshDatabase;

    public static function periodProvider(): array
    {
        // [trạng thái, ngày bắt đầu lệch hôm nay, ngày kết thúc lệch hôm nay, đang hiệu lực]
        return [
            'đang trong hạn' => [SubscriptionStatus::Active, -5, 5, true],
            'ngày bắt đầu là hôm nay' => [SubscriptionStatus::Active, 0, 5, true],
            'ngày kết thúc là hôm nay' => [SubscriptionStatus::Active, -5, 0, true],
            'đã hết hạn' => [SubscriptionStatus::Active, -30, -1, false],
            'chưa bắt đầu' => [SubscriptionStatus::Active, 1, 30, false],
            'chờ thanh toán' => [SubscriptionStatus::Pending, -5, 5, false],
            'tạm ngưng' => [SubscriptionStatus::Suspended, -5, 5, false],
            'đã hủy' => [SubscriptionStatus::Cancelled, -5, 5, false],
        ];
    }

    #[DataProvider('periodProvider')]
    public function test_active_rule(SubscriptionStatus $status, int $start, int $end, bool $expected): void
    {
        $subscription = Subscription::factory()->create([
            'status' => $status,
            'start_date' => today()->addDays($start),
            'end_date' => today()->addDays($end),
        ]);

        $this->assertSame($expected, $subscription->isActiveOn());
        $this->assertSame($expected, Subscription::query()->activeOn()->whereKey($subscription->id)->exists());
    }
}
