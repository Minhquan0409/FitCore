<?php

namespace App\Services;

use App\Enums\CatalogStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlanCategory;
use App\Enums\SubscriptionAction;
use App\Enums\SubscriptionStatus;
use App\Enums\SubscriptionType;
use App\Events\MembershipActivated;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vòng đời gói đăng ký: pending → active ⇄ suspended, và → cancelled. Gói không bao giờ bị xóa.
 */
class SubscriptionService
{
    /** Thử lại khi database hủy giao dịch do khóa chéo. */
    public const ATTEMPTS = 3;

    public function __construct(
        private ClassBookingService $classBookings,
        private ActivityLogger $activity,
        private PtAppointmentCoverage $appointments,
    ) {}

    /**
     * Gói mới chờ thanh toán; ngày hiệu lực chỉ được tính khi xác nhận thanh toán.
     *
     * @throws ValidationException
     */
    public function register(Member $member, MembershipPlan $plan, User $actor): Subscription
    {
        return DB::transaction(function () use ($member, $plan, $actor) {
            if (! $this->lockAccount($member)->isActive()) {
                $this->reject('membership_plan_id', 'Hội viên đã ngừng hoạt động, không thể đăng ký gói.');
            }

            if ($this->hasSuspension($member->id)) {
                $this->reject('membership_plan_id', 'Hội viên đang tạm ngưng gói. Hãy mở lại trước khi đăng ký thêm.');
            }

            $plan = $plan->fresh();

            if ($plan->status !== CatalogStatus::Active) {
                $this->reject('membership_plan_id', 'Gói tập đã ngừng áp dụng.');
            }

            if ($member->subscriptions()->where('status', SubscriptionStatus::Pending)->exists()) {
                $this->reject('membership_plan_id', 'Hội viên đang có một đăng ký chờ thanh toán. Hãy hoàn tất hoặc hủy đăng ký đó trước.');
            }

            $subscription = new Subscription([
                'member_id' => $member->id,
                'membership_plan_id' => $plan->id,
                'plan_name' => $plan->name,
                'category' => $plan->category,
                'pt_sessions' => $plan->pt_sessions,
                'gym_class_id' => $plan->gym_class_id,
                'price' => $plan->price,
                'duration_days' => $plan->duration_days,
                'type' => $this->nextType($member, $plan),
                'created_by' => $actor->id,
            ]);
            $subscription->forceFill(['status' => SubscriptionStatus::Pending])->save();
            $this->activity->record('subscription.created', $subscription, [
                'after' => ['price' => $subscription->price, 'duration_days' => $subscription->duration_days],
            ], $actor);

            return $subscription;
        }, self::ATTEMPTS);
    }

    /**
     * Phải gọi bên trong transaction đã khóa tài khoản hội viên.
     * Gym và Combo chung một nhóm, mỗi bộ môn một nhóm: còn gói cùng nhóm thì nối tiếp sau đó.
     * Gói PT dùng được ngay; hạn cộng nối vào hạn xa nhất của số buổi còn lại (kể cả trong Combo đang chạy).
     */
    public function activate(Subscription $subscription): void
    {
        if ($subscription->category === PlanCategory::Pt) {
            $start = today();
            $base = Subscription::query()
                ->where('member_id', $subscription->member_id)
                ->activeOn()
                ->withPtBalance()
                ->max('end_date');
            $end = ($base ? Carbon::parse($base)->startOfDay() : today()->subDay())->addDays($subscription->duration_days);
        } else {
            $start = $this->nextStartDate($subscription->member_id, $subscription->category, $subscription->gym_class_id);
            $end = $start->copy()->addDays($subscription->duration_days - 1);
        }

        $subscription->forceFill([
            'status' => SubscriptionStatus::Active,
            'start_date' => $start,
            'end_date' => $end,
        ])->save();

        MembershipActivated::dispatch($subscription);
    }

    /** Ngày bắt đầu nếu kích hoạt hôm nay một gói Gym, Combo hoặc lớp bộ môn. */
    public function nextStartDate(int $memberId, PlanCategory $category, ?int $gymClassId): CarbonInterface
    {
        $lastEnd = $this->sameCategory(Subscription::query(), $category, $gymClassId)
            ->where('member_id', $memberId)
            ->where('status', SubscriptionStatus::Active)
            ->whereDate('end_date', '>=', today()->toDateString())
            ->max('end_date');

        return $lastEnd ? Carbon::parse($lastEnd)->startOfDay()->addDay() : today();
    }

    /**
     * Giao dịch đã thu tiền được giữ nguyên (hoàn tiền chưa hỗ trợ); giao dịch đang chờ bị hủy theo.
     * Gói đang hiệu lực bị hủy thì các gói cùng nhóm xếp phía sau được kéo lên lấp khoảng trống (xem closeGapAfter).
     *
     * @throws ValidationException
     */
    public function cancel(Subscription $subscription, string $reason, User $actor): Subscription
    {
        $member = $subscription->member;

        return DB::transaction(function () use ($subscription, $member, $reason, $actor) {
            $this->lockAccount($member);
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if (! $subscription->isCancellable()) {
                $this->reject('reason', 'Gói đã hủy hoặc đã hết hạn, không thể hủy.');
            }

            $this->cancelLocked($subscription, $reason, $actor);

            return $subscription;
        }, self::ATTEMPTS);
    }

    /** Phải gọi bên trong transaction đã khóa tài khoản hội viên và dòng gói đăng ký. */
    public function cancelLocked(Subscription $subscription, string $reason, User $actor): void
    {
        $previous = $subscription->status;
        $subscription->forceFill(['status' => SubscriptionStatus::Cancelled])->save();

        if ($previous === SubscriptionStatus::Active) {
            $this->closeGapAfter($subscription);
            $this->withdrawPtExtension($subscription, today());
        } elseif ($previous === SubscriptionStatus::Suspended) {
            // Thời gian ngưng được cộng bù, nên phần chưa dùng tính từ ngày tạm ngưng.
            $this->withdrawPtExtension($subscription, $this->suspendedSince($subscription));
        }

        $this->classBookings->releaseUncovered($subscription->member, $actor);
        $this->appointments->releaseUncovered($subscription->member, $actor);

        foreach ($subscription->payments()->where('status', PaymentStatus::Pending)->get() as $payment) {
            $payment->forceFill(['status' => PaymentStatus::Cancelled])->save();
            $payment->logs()->create(['user_id' => $actor->id, 'action' => 'payment.cancelled', 'changes' => ['reason' => $reason]]);
        }

        $this->logEvent($subscription, SubscriptionAction::Cancelled, $subscription->start_date, $subscription->end_date, $actor, $reason);
    }

    /**
     * Gói bị hủy trả lại khoảng thời gian chưa dùng: các gói cùng nhóm xếp phía sau được kéo lên
     * đúng bằng số ngày đó, để không còn khoảng trống và gói mua sau bắt đầu ngay khi thanh toán.
     * Gói đang chạy trả lại từ hôm nay; gói chưa bắt đầu trả lại toàn bộ. Chuỗi của gói PT do withdrawPtExtension xử lý.
     * Phải gọi bên trong transaction đã khóa tài khoản hội viên.
     */
    private function closeGapAfter(Subscription $cancelled): void
    {
        if ($cancelled->category === PlanCategory::Pt) {
            return;
        }

        $freedFrom = $cancelled->start_date->gt(today()) ? $cancelled->start_date : today();
        $days = (int) $freedFrom->diffInDays($cancelled->end_date) + 1;

        $this->sameCategory(Subscription::query(), $cancelled->category, $cancelled->gym_class_id)
            ->where('member_id', $cancelled->member_id)
            ->where('status', SubscriptionStatus::Active)
            ->whereDate('start_date', '>', $cancelled->end_date->toDateString())
            ->lockForUpdate()
            ->get()
            ->each(fn (Subscription $next) => $next->forceFill([
                'start_date' => $next->start_date->copy()->subDays($days),
                'end_date' => $next->end_date->copy()->subDays($days),
            ])->save());
    }

    /**
     * Gói PT cộng nối có hạn = hạn gói trước + thời hạn của nó. Gói trước bị hủy thì rút lại số ngày chưa dùng
     * ở mọi gói cộng nối phía sau. Tạm ngưng cộng bù đều cho cả chuỗi nên quan hệ này không đổi.
     * Phải gọi bên trong transaction đã khóa tài khoản hội viên.
     */
    private function withdrawPtExtension(Subscription $cancelled, CarbonInterface $unusedFrom): void
    {
        if ($cancelled->pt_sessions === null) {
            return;
        }

        $packages = Subscription::query()
            ->where('member_id', $cancelled->member_id)
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Suspended])
            ->whereNotNull('pt_sessions')
            ->orderBy('end_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // Còn gói khác cùng hạn thì các gói phía sau vẫn có chỗ nối.
        if ($packages->contains(fn (Subscription $package) => $package->end_date->isSameDay($cancelled->end_date))) {
            return;
        }

        $freedFrom = $cancelled->start_date->gt($unusedFrom) ? $cancelled->start_date : $unusedFrom;
        $days = (int) $freedFrom->diffInDays($cancelled->end_date) + 1;
        $moved = [$cancelled->end_date->toDateString() => true];

        foreach ($packages->where('category', PlanCategory::Pt) as $package) {
            $base = $package->end_date->copy()->subDays($package->duration_days)->toDateString();

            if (isset($moved[$base])) {
                $moved[$package->end_date->toDateString()] = true;
                $package->forceFill(['end_date' => $package->end_date->copy()->subDays($days)])->save();
            }
        }
    }

    /**
     * Tạm ngưng gói đang hiệu lực cùng mọi gói nối tiếp, để không gói nào tự chạy trong lúc ngưng.
     *
     * @throws ValidationException
     */
    public function suspend(Subscription $subscription, string $reason, User $actor): Subscription
    {
        $member = $subscription->member;

        return DB::transaction(function () use ($subscription, $member, $reason, $actor) {
            $this->lockAccount($member);
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if (! $subscription->isActiveOn()) {
                $this->reject('reason', 'Chỉ tạm ngưng được gói đang hiệu lực.');
            }

            $remaining = Subscription::query()
                ->where('member_id', $subscription->member_id)
                ->where('status', SubscriptionStatus::Active)
                ->whereDate('end_date', '>=', today()->toDateString())
                ->lockForUpdate()
                ->get();

            foreach ($remaining as $item) {
                $item->forceFill(['status' => SubscriptionStatus::Suspended])->save();
                $this->logEvent($item, SubscriptionAction::Suspended, today(), $item->end_date, $actor, $reason);
            }

            $this->classBookings->releaseUncovered($member, $actor);
            $this->appointments->releaseUncovered($member, $actor);

            return $subscription->refresh();
        }, self::ATTEMPTS);
    }

    /**
     * Mở lại mọi gói đang ngưng: cộng bù số ngày đã ngưng, gói chưa bắt đầu thì dời cả hai đầu.
     *
     * @throws ValidationException
     */
    public function resume(Subscription $subscription, User $actor): Subscription
    {
        $member = $subscription->member;

        return DB::transaction(function () use ($subscription, $member, $actor) {
            $this->lockAccount($member);
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if ($subscription->status !== SubscriptionStatus::Suspended) {
                $this->reject('subscription', 'Gói không ở trạng thái tạm ngưng.');
            }

            $suspended = Subscription::query()
                ->where('member_id', $subscription->member_id)
                ->where('status', SubscriptionStatus::Suspended)
                ->lockForUpdate()
                ->get();

            foreach ($suspended as $item) {
                $since = $this->suspendedSince($item);
                $days = (int) $since->diffInDays(today());
                $notStarted = $item->start_date->gt($since);

                $item->forceFill([
                    'status' => SubscriptionStatus::Active,
                    'start_date' => $notStarted ? $item->start_date->copy()->addDays($days) : $item->start_date,
                    'end_date' => $item->end_date->copy()->addDays($days),
                ])->save();

                $this->logEvent($item, SubscriptionAction::Resumed, today(), $item->end_date, $actor);
            }

            return $subscription->refresh();
        }, self::ATTEMPTS);
    }

    private function suspendedSince(Subscription $subscription): CarbonInterface
    {
        return $subscription->events()->where('action', SubscriptionAction::Suspended)->latest('id')->firstOrFail()->from_date;
    }

    public function hasSuspension(int $memberId): bool
    {
        return Subscription::query()
            ->where('member_id', $memberId)
            ->where('status', SubscriptionStatus::Suspended)
            ->exists();
    }

    /**
     * Đã từng kích hoạt gói cùng nhóm thì lần đăng ký sau là gia hạn.
     * Không truyền gói: hội viên đã từng có gói bất kỳ hay chưa.
     */
    public function nextType(Member $member, ?MembershipPlan $plan = null): SubscriptionType
    {
        $query = $member->subscriptions()->getQuery();

        if ($plan) {
            $this->sameCategory($query, $plan->category, $plan->gym_class_id);
        }

        $renewing = $query
            ->whereNotNull('start_date')
            ->where('status', '!=', SubscriptionStatus::Cancelled)
            ->exists();

        return $renewing ? SubscriptionType::Renewal : SubscriptionType::NewSubscription;
    }

    /** Mọi thay đổi gói và thanh toán của một hội viên đi tuần tự qua khóa này. */
    public function lockAccount(Member $member): User
    {
        return User::query()->lockForUpdate()->findOrFail($member->user_id);
    }

    /** Gym và Combo cùng nhóm; PT một nhóm; mỗi bộ môn một nhóm. */
    private function sameCategory(Builder $query, PlanCategory $category, ?int $gymClassId): Builder
    {
        return match ($category) {
            PlanCategory::Gym, PlanCategory::Combo => $query->whereIn('category', [PlanCategory::Gym, PlanCategory::Combo]),
            PlanCategory::Pt => $query->where('category', PlanCategory::Pt),
            PlanCategory::GymClass => $query->where('category', PlanCategory::GymClass)->where('gym_class_id', $gymClassId),
        };
    }

    private function logEvent(Subscription $subscription, SubscriptionAction $action, ?CarbonInterface $from, ?CarbonInterface $to, User $actor, ?string $reason = null): void
    {
        $subscription->events()->create([
            'action' => $action,
            'from_date' => $from,
            'to_date' => $to,
            'reason' => $reason,
            'performed_by' => $actor->id,
        ]);

        $this->activity->record('subscription.'.$action->value, $subscription, ['reason' => $reason], $actor);
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
