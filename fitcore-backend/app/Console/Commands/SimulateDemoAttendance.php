<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Enums\PlanCategory;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Sinh lượt điểm danh DEMO để biểu đồ có dữ liệu khi trình diễn.
 * Chỉ chọn hội viên có gói còn hiệu lực đúng ngày đó, chỉ ghi giờ đã trôi qua.
 *
 * Giờ vào, giờ ra của mỗi hội viên cố định theo (ngày, hội viên) nên lần chạy sau nhận ra được
 * lượt demo: ghi giờ ra khi đến giờ và bù ngày bị dừng giữa chừng. Ngày đã qua có lượt thật
 * thì không thêm gì.
 *
 * php artisan demo:attendance            (30 ngày gần nhất)
 * php artisan demo:attendance --days=7
 */
class SimulateDemoAttendance extends Command
{
    protected $signature = 'demo:attendance {--days=30 : Số ngày gần nhất cần lấp, tính cả hôm nay}';

    protected $description = 'Sinh dữ liệu điểm danh demo cho những ngày còn trống (không chạy trên production)';

    /** Tỷ lệ phần trăm hội viên đủ điều kiện đến tập mỗi ngày. */
    private const MIN_RATE = 38;

    private const MAX_RATE = 50;

    /** Trọng số theo giờ: đông vào sáng sớm và sau giờ làm. Giờ không liệt kê có trọng số 1. */
    private const HOUR_WEIGHTS = [6 => 3, 7 => 2, 17 => 3, 18 => 4, 19 => 3];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Không được sinh dữ liệu demo trên môi trường production.');

            return self::FAILURE;
        }

        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 366]]);

        if ($days === false) {
            $this->error('--days phải là số nguyên từ 1 đến 366.');

            return self::INVALID;
        }

        $recorder = User::query()->where('role', Role::Admin)->orderBy('id')->value('id');

        if ($recorder === null) {
            $this->error('Cần ít nhất một tài khoản Admin để ghi nhận điểm danh.');

            return self::FAILURE;
        }

        $total = 0;

        for ($date = today()->subDays($days - 1); $date->lte(today()); $date->addDay()) {
            $total += DB::transaction(fn () => $this->fill($date->copy(), $recorder));
        }

        $this->info("Đã sinh {$total} lượt điểm danh demo.");

        return self::SUCCESS;
    }

    private function fill(Carbon $date, int $recorder): int
    {
        $visits = Attendance::query()
            ->whereBetween('checked_in_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->get();
        $demo = $visits->filter(fn (Attendance $visit) => $visit->checked_in_at->equalTo($this->visitFor($date, $visit->member_id)[0]));

        $this->checkOutFinished($date, $demo);

        // Ngày đã qua có lượt không phải demo là dữ liệu thật, không chen thêm.
        if (! $date->isToday() && $demo->count() < $visits->count()) {
            return 0;
        }

        $visited = $visits->pluck('member_id')->flip();
        $due = $this->plan($date)->filter(fn (array $visit) => $visit[1]->lte(now()));
        // Không vượt quá số lượt đáng có đến lúc này, kể cả khi đã có lượt check-in thật.
        $missing = $due->reject(fn (array $visit) => isset($visited[$visit[0]]))
            ->take(max(0, $due->count() - $visits->count()));

        foreach ($missing as [$memberId, $in, $out]) {
            (new Attendance)->forceFill([
                'member_id' => $memberId,
                'checked_in_at' => $in,
                'checked_out_at' => $out?->lte(now()) ? $out : null,
                'recorded_by' => $recorder,
                'created_at' => $in,
                'updated_at' => $in,
            ])->save();
        }

        return $missing->count();
    }

    /** Ghi giờ ra cho lượt demo được tạo lúc hội viên còn đang tập. */
    private function checkOutFinished(Carbon $date, iterable $demo): void
    {
        foreach ($demo as $visit) {
            $out = $this->visitFor($date, $visit->member_id)[1];

            if ($visit->checked_out_at === null && $out?->lte(now())) {
                $visit->update(['checked_out_at' => $out]);
            }
        }
    }

    /** Các lượt của cả ngày, xếp theo giờ vào: [mã hội viên, giờ vào, giờ ra]. */
    private function plan(Carbon $date): Collection
    {
        $rate = $this->random($date->toDateString())->getInt(self::MIN_RATE, self::MAX_RATE);

        return collect($this->eligibleMembers($date))
            ->filter(fn (int $memberId) => $this->random("{$date->toDateString()}:attend:{$memberId}")->getInt(1, 100) <= $rate)
            ->map(fn (int $memberId) => [$memberId, ...$this->visitFor($date, $memberId)])
            ->sortBy(fn (array $visit) => $visit[1]->getTimestamp())
            ->values();
    }

    /**
     * Giờ vào, giờ ra của một hội viên trong một ngày. Khoảng 2% lượt quên check-out.
     *
     * @return array{Carbon, ?Carbon}
     */
    private function visitFor(Carbon $date, int $memberId): array
    {
        $random = $this->random("{$date->toDateString()}:{$memberId}");
        $opens = $date->copy()->setTimeFromTimeString(config('gym.opens_at'));
        $closes = $date->copy()->setTimeFromTimeString(config('gym.closes_at'));
        $slots = $this->slots($opens, $closes);

        $in = $slots[$random->getInt(0, count($slots) - 1)]->copy()->addMinutes($random->getInt(0, 14))
            ->min($closes->copy()->subMinute());
        $out = $in->copy()->addMinutes($random->getInt(45, 110))->min($closes);

        return [$in, $random->getInt(1, 100) <= 2 ? null : $out];
    }

    private function random(string $key): Randomizer
    {
        return new Randomizer(new Mt19937(crc32($key)));
    }

    /**
     * Các mốc 15 phút trong giờ mở cửa; giờ đông người được lặp lại nhiều lần.
     *
     * @return list<Carbon>
     */
    private function slots(Carbon $opens, Carbon $closes): array
    {
        $slots = [];

        for ($slot = $opens->copy(); $slot->lt($closes); $slot->addMinutes(15)) {
            array_push($slots, ...array_fill(0, self::HOUR_WEIGHTS[$slot->hour] ?? 1, $slot->copy()));
        }

        return $slots;
    }

    /** Cùng điều kiện với check-in thật, xét tại ngày cần sinh. */
    private function eligibleMembers(Carbon $date): array
    {
        return Subscription::query()
            ->activeOn($date)
            ->where(fn ($query) => $query
                ->where('category', '!=', PlanCategory::Pt)
                ->orWhere(fn ($query) => $query->withPtBalance()))
            // Hội viên demo "nguy cơ nghỉ tập" phải giữ nguyên là không đến.
            ->whereHas('member.user', fn ($query) => $query
                ->where('status', AccountStatus::Active)
                ->where('email', 'not like', '%'.SimulateDemoHistory::RISK_DOMAIN))
            ->orderBy('member_id')
            ->distinct()
            ->pluck('member_id')
            ->all();
    }
}
