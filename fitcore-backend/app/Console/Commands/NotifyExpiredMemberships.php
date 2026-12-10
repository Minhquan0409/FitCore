<?php

namespace App\Console\Commands;

use App\Enums\SubscriptionStatus;
use App\Events\MembershipExpired;
use App\Models\Subscription;
use Illuminate\Console\Command;

/**
 * Phát MembershipExpired đúng một lần cho mỗi gói đã qua ngày hết hạn. Việc "nhận" gói bằng một
 * câu UPDATE có điều kiện nên hai lần chạy chồng nhau không báo trùng. Lịch chạy ở routes/console.php.
 */
class NotifyExpiredMemberships extends Command
{
    protected $signature = 'memberships:notify-expired';

    protected $description = 'Gửi thông báo cho hội viên có gói tập đã hết hạn (mỗi gói một lần)';

    public function handle(): int
    {
        $count = 0;

        Subscription::query()
            ->where('status', SubscriptionStatus::Active)
            ->whereDate('end_date', '<', today()->toDateString())
            ->whereNull('expired_notified_at')
            ->with('member.user')
            ->lazyById()
            ->each(function (Subscription $subscription) use (&$count) {
                $claimed = Subscription::query()
                    ->whereKey($subscription->id)
                    ->whereNull('expired_notified_at')
                    ->update(['expired_notified_at' => now()]);

                if ($claimed === 1) {
                    MembershipExpired::dispatch($subscription);
                    $count++;
                }
            });

        $this->info("Đã thông báo {$count} gói hết hạn.");

        return self::SUCCESS;
    }
}
