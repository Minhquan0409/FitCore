<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PlanCategory;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Enums\SubscriptionType;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\User;
use App\Services\MemberService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Sinh dữ liệu DEMO để báo cáo giữ chân có số liệu: lịch sử gói đã hết hạn và vài hội viên mới
 * đang có nguy cơ nghỉ tập.
 *
 * Chuỗi gói được dựng lùi từ gói hiện tại của hội viên về ngày tham gia nên không chồng lên gói đang có.
 * Khoảng cách tới gói sau ngắn là có gia hạn, dài hơn thời gian chờ là không. Mỗi gói kèm một giao dịch
 * đã thu (tính vào doanh thu của tháng tương ứng) và được đánh dấu đã báo hết hạn để không gửi thông báo.
 * Kết quả cố định theo hội viên; đã sinh rồi thì không sinh thêm.
 *
 * Hội viên nguy cơ được tính tại ngày sinh dữ liệu nên sau vài ngày sẽ đổi lý do; xóa rồi sinh lại để làm mới.
 *
 * php artisan demo:history
 * php artisan demo:history --remove   (xóa đúng dữ liệu do lệnh này sinh)
 */
class SimulateDemoHistory extends Command
{
    protected $signature = 'demo:history {--remove : Xóa lịch sử demo đã sinh}';

    protected $description = 'Sinh dữ liệu demo cho báo cáo giữ chân hội viên (không chạy trên production)';

    /** Email của hội viên demo có nguy cơ nghỉ tập; lệnh sinh điểm danh demo bỏ qua các tài khoản này. */
    public const RISK_DOMAIN = '@risk.demo.fitcore.test';

    /** Đánh dấu giao dịch do lệnh này tạo, để nhận ra và xóa đúng. */
    private const MARK = 'demo-history-';

    /** Phần trăm số lần hội viên không gia hạn, theo nhóm gói. */
    private const CHURN_GYM = 28;

    private const CHURN_CLASS = 40;

    /** Phần trăm hội viên có gói lớp được sinh lịch sử lớp. */
    private const CLASS_HISTORY = 45;

    /** [tên, giới tính, mã gói, số ngày đến hạn (âm: đã hết), lần đến cuối cách đây mấy ngày (null: chưa đến)] */
    private const AT_RISK = [
        // Lâu không đến: đang có gói nhưng đã hơn 14 ngày không check-in.
        ['Phạm Gia Khiêm', 'male', 'GYM03', 51, 20],
        ['Đỗ Thảo Nguyên', 'female', 'GYM03', 61, null],
        ['Vũ Hữu Phước', 'male', 'GYM03', 66, 16],
        ['Bùi Khánh Vân', 'female', 'GYM03', 70, null],
        // Sắp hết hạn: còn tối đa 7 ngày, chưa mua tiếp.
        ['Ngô Đức Trí', 'male', 'GYM01', 2, 1],
        ['Lý Bảo Ngân', 'female', 'GYM01', 4, 2],
        ['Hồ Quang Vinh', 'male', 'GYM01', 6, 3],
        // Vừa hết hạn: hết gói trong 30 ngày qua.
        ['Đặng Mỹ Duyên', 'female', 'GYM01', -4, 6],
        ['Dương Tấn Lộc', 'male', 'GYM01', -11, 15],
        ['Mai Tuyết Nhi', 'female', 'GYM01', -22, 25],
    ];

    public function handle(MemberService $members): int
    {
        if (app()->isProduction()) {
            $this->error('Không được sinh dữ liệu demo trên môi trường production.');

            return self::FAILURE;
        }

        return $this->option('remove') ? $this->remove() : $this->create($members);
    }

    private function create(MemberService $members): int
    {
        $admin = User::query()->where('role', Role::Admin)->orderBy('id')->value('id');
        $plans = MembershipPlan::query()->whereIn('code', ['GYM01', 'GYM03', 'COMBO01'])->get()->keyBy('code');

        if ($admin === null || $plans->count() < 3) {
            $this->error('Cần một tài khoản Admin và các gói GYM01, GYM03, COMBO01.');

            return self::FAILURE;
        }

        [$packages, $atRisk] = DB::transaction(fn () => [
            $this->history($admin, $plans->all()),
            $this->atRiskMembers($members, $admin, $plans->all()),
        ]);

        $this->info("Đã sinh {$packages} gói lịch sử và {$atRisk} hội viên có nguy cơ nghỉ tập.");

        return self::SUCCESS;
    }

    /** Lịch sử của hội viên đang có; đã sinh rồi thì bỏ qua. */
    private function history(int $admin, array $plans): int
    {
        if (Payment::query()->where('idempotency_key', 'like', self::MARK.'%')->exists()) {
            return 0;
        }

        $total = 0;

        Member::query()->with(['subscriptions' => fn ($query) => $query->with('plan')->where('status', SubscriptionStatus::Active)])
            ->whereHas('subscriptions')
            ->whereDoesntHave('user', fn ($query) => $query->where('email', 'like', '%'.self::RISK_DOMAIN))
            ->lazyById()
            ->each(function (Member $member) use ($admin, $plans, &$total) {
                $total += $this->gymHistory($member, $admin, $plans);
                $total += $this->classHistory($member, $admin);
            });

        return $total;
    }

    /** Hội viên mới cho từng lý do nguy cơ, để không phải sửa dữ liệu của hội viên đang có. */
    private function atRiskMembers(MemberService $members, int $admin, array $plans): int
    {
        if (User::query()->where('email', 'like', '%'.self::RISK_DOMAIN)->exists()) {
            return 0;
        }

        foreach (self::AT_RISK as $index => [$name, $gender, $code, $endsIn, $visitedAgo]) {
            $plan = $plans[$code];
            $end = today()->addDays($endsIn);
            $start = $end->copy()->subDays($plan->duration_days - 1);

            $member = $members->create([
                'name' => $name,
                'email' => sprintf('risk%02d', $index + 1).self::RISK_DOMAIN,
                'phone' => sprintf('09000000%02d', $index + 1),
                'password' => env('SEED_PASSWORD', 'password'),
                'gender' => $gender,
                'joined_at' => $start->toDateString(),
            ]);
            $this->sell($member, $admin, $plan, $start, $end, true);

            if ($visitedAgo !== null) {
                $checkIn = today()->subDays($visitedAgo)->setTime(18, 0);
                (new Attendance)->forceFill([
                    'member_id' => $member->id,
                    'checked_in_at' => $checkIn,
                    'checked_out_at' => $checkIn->copy()->addHour(),
                    'recorded_by' => $admin,
                    'created_at' => $checkIn,
                    'updated_at' => $checkIn,
                ])->save();
            }
        }

        return count(self::AT_RISK);
    }

    /** Gym và Combo chung một nhóm gia hạn: phần lớn là gói Gym 1 tháng, xen gói 3 tháng và Combo. */
    private function gymHistory(Member $member, int $admin, array $plans): int
    {
        $current = $member->subscriptions->whereIn('category', [PlanCategory::Gym, PlanCategory::Combo]);
        $random = $this->random("{$member->id}:gym");

        return $current->isEmpty() ? 0 : $this->chain($member, $admin, $current->min('start_date'), self::CHURN_GYM, $random, function () use ($random, $plans) {
            $pick = $random->getInt(1, 100);

            return $plans[$pick <= 70 ? 'GYM01' : ($pick <= 88 ? 'GYM03' : 'COMBO01')];
        });
    }

    /** Một phần hội viên đã học cùng bộ môn từ trước. */
    private function classHistory(Member $member, int $admin): int
    {
        $current = $member->subscriptions->where('category', PlanCategory::GymClass)->sortBy('start_date')->first();
        $random = $this->random("{$member->id}:class");

        if (! $current?->plan || $random->getInt(1, 100) > self::CLASS_HISTORY) {
            return 0;
        }

        return $this->chain($member, $admin, $current->start_date, self::CHURN_CLASS, $random, fn () => $current->plan);
    }

    /**
     * Dựng lùi từ ngày bắt đầu gói hiện tại cho đến ngày hội viên tham gia.
     *
     * @param  callable(): MembershipPlan  $nextPlan
     */
    private function chain(Member $member, int $admin, Carbon $before, int $churn, Randomizer $random, callable $nextPlan): int
    {
        $periods = [];
        $grace = (int) config('gym.renewal_grace_days');

        while (true) {
            $plan = $nextPlan();
            // Nghỉ quá thời gian chờ là không gia hạn; còn lại mua tiếp ngay hoặc sau vài ngày.
            $gap = $random->getInt(1, 100) <= $churn
                ? $random->getInt($grace + 1, $grace + 30)
                : max(0, $random->getInt(-10, 10));
            $end = $before->copy()->subDays($gap + 1);
            $start = $end->copy()->subDays($plan->duration_days - 1);

            // Chỉ giữ gói đã hết hạn và nằm sau ngày tham gia.
            if ($end->gte(today()) || $start->lt($member->joined_at)) {
                break;
            }

            $periods[] = [$plan, $start, $end];
            $before = $start;
        }

        foreach (array_reverse($periods) as $index => [$plan, $start, $end]) {
            $this->sell($member, $admin, $plan, $start, $end, $index === 0);
        }

        return count($periods);
    }

    private function sell(Member $member, int $admin, MembershipPlan $plan, Carbon $start, Carbon $end, bool $first): void
    {
        $paidAt = $start->copy()->setTime(9, 0);

        $subscription = new Subscription;
        $subscription->forceFill([
            'member_id' => $member->id,
            'membership_plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'category' => $plan->category,
            'pt_sessions' => $plan->pt_sessions,
            'gym_class_id' => $plan->gym_class_id,
            'price' => $plan->price,
            'duration_days' => $plan->duration_days,
            'type' => $first ? SubscriptionType::NewSubscription : SubscriptionType::Renewal,
            'status' => SubscriptionStatus::Active,
            'start_date' => $start,
            'end_date' => $end,
            // Chỉ gói đã qua mới đánh dấu; gói còn hạn vẫn được báo khi hết hạn.
            'expired_notified_at' => $end->lt(today()) ? $end->copy()->addDay()->setTime(0, 10) : null,
            'created_by' => $admin,
            'created_at' => $paidAt,
            'updated_at' => $paidAt,
        ])->save();

        $payment = new Payment;
        $payment->forceFill([
            'code' => 'TMP'.Str::random(16),
            'idempotency_key' => self::MARK.$subscription->id,
            'subscription_id' => $subscription->id,
            'member_id' => $member->id,
            'amount' => $plan->price,
            'method' => PaymentMethod::Cash,
            'status' => PaymentStatus::Paid,
            'note' => 'Dữ liệu demo lịch sử',
            'paid_at' => $paidAt,
            'confirmed_by' => $admin,
            'created_at' => $paidAt,
            'updated_at' => $paidAt,
        ])->save();
        $payment->update(['code' => sprintf('GD%06d', $payment->id)]);
    }

    private function remove(): int
    {
        $demo = Payment::query()->where('idempotency_key', 'like', self::MARK.'%')->pluck('subscription_id');

        if (PtSessionRecord::query()->whereIn('subscription_id', $demo)->exists()) {
            $this->error('Gói demo đã có buổi PT. Hãy chạy demo:payroll --remove cho các tháng đã sinh (hoặc demo:pt --remove) trước.');

            return self::FAILURE;
        }

        [$packages, $atRisk] = DB::transaction(function () {
            $marked = Payment::query()->where('idempotency_key', 'like', self::MARK.'%');
            $ids = (clone $marked)->pluck('subscription_id');
            $marked->delete();
            $packages = Subscription::query()->whereKey($ids)->delete();

            $users = User::query()->where('email', 'like', '%'.self::RISK_DOMAIN)->with('member')->get();

            foreach ($users as $user) {
                $user->member?->attendances()->delete();
                // Admin có thể đã nhắn thử cho hội viên demo.
                $conversation = $user->member?->conversation()->first();
                $conversation?->messages()->delete();
                $conversation?->delete();
                $user->member?->delete();
                $user->delete();
            }

            return [$packages, $users->count()];
        });

        $this->info("Đã xóa {$packages} gói và {$atRisk} hội viên demo.");

        return self::SUCCESS;
    }

    private function random(string $key): Randomizer
    {
        return new Randomizer(new Mt19937(crc32("history:{$key}")));
    }
}
