<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Enums\PtAppointmentStatus;
use App\Enums\Role;
use App\Models\Member;
use App\Models\PtAppointment;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PtAppointmentService;
use App\Services\PtSessionService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Sinh lịch hẹn PT DEMO quanh ngày chạy: buổi đã hoàn thành (có trừ buổi), vắng, hủy, vài buổi quá giờ
 * chưa xác nhận, và lịch hôm nay cùng các ngày tới. Chỉ dùng hội viên còn buổi PT và đã được phân công.
 *
 * Lịch sắp tới đi qua đúng kiểm tra trùng giờ và số buổi còn lại của PtAppointmentService. Ghi thẳng
 * vào database nên không gửi thông báo, không ghi nhật ký. Lịch demo nhận ra bằng ghi chú "Demo · ".
 * Sau vài ngày lịch sắp tới sẽ thành quá giờ; xóa rồi sinh lại để làm mới.
 *
 * php artisan demo:pt
 * php artisan demo:pt --remove   (xóa đúng lịch do lệnh này sinh và trả lại buổi đã trừ)
 */
class SimulateDemoPtSchedule extends Command
{
    protected $signature = 'demo:pt {--remove : Xóa lịch PT demo đã sinh}';

    protected $description = 'Sinh lịch hẹn PT demo (không chạy trên production)';

    public const MARK = 'Demo · ';

    private const PAST_DAYS = 14;

    private const FUTURE_DAYS = 7;

    private const MINUTES = 60;

    private const HOURS = [6, 7, 8, 9, 10, 14, 15, 16, 17, 18, 19, 20];

    /** Số huấn luyện viên có thêm một buổi hôm qua chưa xác nhận, để thấy cảnh báo. */
    private const OVERDUE_TRAINERS = 3;

    private const FOCUS = ['Chân và mông', 'Ngực và tay sau', 'Lưng và tay trước', 'Vai và bụng', 'Toàn thân', 'Cardio và core'];

    private const CANCEL_REASONS = ['Hội viên bận đột xuất', 'Hội viên xin dời lịch', 'Huấn luyện viên có việc gia đình'];

    /** @var array<string, true> giờ huấn luyện viên đã dùng và ngày hội viên đã có lịch */
    private array $taken = [];

    private int $admin;

    public function handle(PtAppointmentService $appointments, PtSessionService $sessions): int
    {
        if (app()->isProduction()) {
            $this->error('Không được sinh dữ liệu demo trên môi trường production.');

            return self::FAILURE;
        }

        return $this->option('remove') ? $this->remove() : $this->create($appointments, $sessions);
    }

    private function create(PtAppointmentService $appointments, PtSessionService $sessions): int
    {
        if ($this->demo()->exists()) {
            $this->info('Đã có lịch PT demo. Muốn làm mới thì chạy demo:pt --remove rồi sinh lại.');

            return self::SUCCESS;
        }

        $admin = User::query()->where('role', Role::Admin)->orderBy('id')->value('id');

        if ($admin === null) {
            $this->error('Cần ít nhất một tài khoản Admin.');

            return self::FAILURE;
        }

        $this->admin = $admin;
        $members = $this->members();

        if ($members->isEmpty()) {
            $this->error('Không có hội viên nào vừa còn buổi PT vừa được phân công huấn luyện viên.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($members, $appointments, $sessions) {
            $members->groupBy(fn (Member $member) => $member->currentAssignment->trainer_id)
                ->sortKeys()
                ->values()
                ->each(fn (Collection $group, int $trainer) => $group->values()->each(
                    fn (Member $member, int $index) => $this->fill($member, $trainer, $index, $appointments, $sessions),
                ));
        });

        $counts = $this->demo()->get()->countBy(fn (PtAppointment $appointment) => $appointment->status->label());
        $this->info('Đã sinh lịch PT demo: '.$counts->map(fn (int $count, string $label) => "{$label} {$count}")->implode(', ').'.');

        return self::SUCCESS;
    }

    /** Hội viên đang hoạt động, còn buổi PT và có huấn luyện viên đang hoạt động. */
    private function members(): Collection
    {
        $usable = fn ($query) => $query->activeOn()->withPtBalance();

        return Member::query()
            ->whereHas('user', fn ($query) => $query->where('status', AccountStatus::Active))
            ->whereHas('currentAssignment.trainer.user', fn ($query) => $query->where('status', AccountStatus::Active))
            ->whereHas('subscriptions', $usable)
            ->with(['currentAssignment.trainer', 'subscriptions' => fn ($query) => $usable($query)->withPtUsage()])
            ->withCount(['ptAppointments as scheduled_count' => fn ($query) => $query->scheduled()])
            ->orderBy('id')
            ->get();
    }

    /**
     * Người đầu tiên của mỗi huấn luyện viên có lịch hôm nay; người thứ hai của vài huấn luyện viên
     * có một buổi hôm qua chưa xác nhận. Luôn chừa ít nhất một buổi chưa hẹn để còn thử "Đặt lịch".
     */
    private function fill(Member $member, int $trainer, int $index, PtAppointmentService $appointments, PtSessionService $sessions): void
    {
        $random = new Randomizer(new Mt19937(crc32('pt:'.today()->toDateString().":{$member->id}")));
        $free = $member->subscriptions->sum(fn (Subscription $item) => $item->pt_sessions - $item->ptUsed()) - $member->scheduled_count;
        $assigned = $member->currentAssignment->started_at->copy()->startOfDay();
        $past = collect(range(2, self::PAST_DAYS))
            ->map(fn (int $days) => today()->subDays($days))
            ->filter(fn (Carbon $day) => $day->gte($assigned))
            ->all();
        $past = $random->shuffleArray(array_values($past));

        // Buổi đã tập: chỉ lấy phần dư, giữ lại ít nhất ba buổi cho lịch sắp tới.
        $toComplete = min($random->getInt(1, 2), max(0, $free - 3));

        while ($toComplete > 0 && $day = array_pop($past)) {
            if ($this->attend($member, $day, $random, $sessions)) {
                $toComplete--;
                $free--;
            }
        }

        // Vắng và hủy không tốn buổi.
        $outcome = $random->getInt(1, 100);

        if ($outcome <= 35 && $day = array_pop($past)) {
            $this->skip($member, $day, $outcome <= 20 ? PtAppointmentStatus::Absent : PtAppointmentStatus::Cancelled, $random);
        }

        if ($index === 1 && $trainer < self::OVERDUE_TRAINERS && $free > 1 && today()->subDay()->gte($assigned)
            && $this->book($member, today()->subDay(), self::HOURS, $random, $appointments)) {
            $free--;
        }

        $upcoming = min($random->getInt(1, 2), max(0, $free - 1));
        $days = $random->shuffleArray(range(1, self::FUTURE_DAYS));

        // Lịch hôm nay: xen kẽ buổi đã đến giờ (xác nhận được ngay) và buổi còn lại trong ngày.
        if ($index === 0 && $upcoming > 0) {
            [$started, $later] = collect(self::HOURS)->partition(fn (int $hour) => today()->setTime($hour, 0)->lte(now()));
            $preferred = $trainer % 2 === 0 ? $started->reverse()->concat($later) : $later->concat($started->reverse());

            if ($this->book($member, today(), $preferred->values()->all(), $random, $appointments, shuffle: false)) {
                $upcoming--;
            }
        }

        while ($upcoming > 0 && $offset = array_pop($days)) {
            if ($this->book($member, today()->addDays($offset), self::HOURS, $random, $appointments)) {
                $upcoming--;
            }
        }
    }

    /** Buổi đã tập: trừ vào gói còn hiệu lực ngày đó, ghi như huấn luyện viên đã xác nhận. */
    private function attend(Member $member, Carbon $day, Randomizer $random, PtSessionService $sessions): bool
    {
        $startsAt = $this->freeSlot($member, $day, $random);
        $package = $startsAt ? $sessions->packageFor($member, $startsAt) : null;

        if (! $package) {
            return false;
        }

        $recorder = $member->currentAssignment->trainer->user_id;
        $appointment = $this->draft($member, $startsAt, $random);
        $appointment->save();

        $record = (new PtSessionRecord)->forceFill([
            'subscription_id' => $package->id,
            'member_id' => $member->id,
            'trainer_id' => $appointment->trainer_id,
            'performed_at' => $startsAt,
            'note' => $appointment->note,
            'idempotency_key' => "appointment:{$appointment->id}",
            'recorded_by' => $recorder,
            'created_at' => $appointment->ends_at,
            'updated_at' => $appointment->ends_at,
        ]);
        $record->save();

        $this->close($appointment, PtAppointmentStatus::Completed, $recorder, ['pt_session_record_id' => $record->id]);
        $this->take($member, $startsAt);

        return true;
    }

    private function skip(Member $member, Carbon $day, PtAppointmentStatus $status, Randomizer $random): void
    {
        if (! $startsAt = $this->freeSlot($member, $day, $random)) {
            return;
        }

        $appointment = $this->draft($member, $startsAt, $random);
        $reason = $status === PtAppointmentStatus::Cancelled
            ? self::CANCEL_REASONS[$random->getInt(0, count(self::CANCEL_REASONS) - 1)]
            : null;

        $this->close($appointment, $status, $member->currentAssignment->trainer->user_id, ['cancel_reason' => $reason]);
        $this->take($member, $startsAt);
    }

    /** Lịch đang chờ: thử từng giờ cho đến khi qua được kiểm tra của PtAppointmentService. */
    private function book(Member $member, Carbon $day, array $hours, Randomizer $random, PtAppointmentService $appointments, bool $shuffle = true): bool
    {
        foreach ($shuffle ? $random->shuffleArray($hours) : $hours as $hour) {
            $startsAt = $day->copy()->setTime($hour, 0);

            if (! $this->canUse($member, $startsAt)) {
                continue;
            }

            $appointment = $this->draft($member, $startsAt, $random);

            try {
                $appointments->ensureBookable($member, $appointment);
            } catch (ValidationException) {
                continue;
            }

            $appointment->save();
            $this->take($member, $startsAt);

            return true;
        }

        return false;
    }

    private function freeSlot(Member $member, Carbon $day, Randomizer $random): ?Carbon
    {
        foreach ($random->shuffleArray(self::HOURS) as $hour) {
            $startsAt = $day->copy()->setTime($hour, 0);

            if ($this->canUse($member, $startsAt)) {
                return $startsAt;
            }
        }

        return null;
    }

    /** Trong giờ mở cửa, huấn luyện viên chưa dùng giờ này và hội viên chưa có lịch demo trong ngày. */
    private function canUse(Member $member, Carbon $startsAt): bool
    {
        return $startsAt->format('H:i') >= config('gym.opens_at')
            && $startsAt->copy()->addMinutes(self::MINUTES)->format('H:i') <= config('gym.closes_at')
            && ! isset($this->taken["t{$member->currentAssignment->trainer_id}:{$startsAt->format('Y-m-d H')}"])
            && ! isset($this->taken["m{$member->id}:{$startsAt->toDateString()}"]);
    }

    private function take(Member $member, Carbon $startsAt): void
    {
        $this->taken["t{$member->currentAssignment->trainer_id}:{$startsAt->format('Y-m-d H')}"] = true;
        $this->taken["m{$member->id}:{$startsAt->toDateString()}"] = true;
    }

    private function draft(Member $member, Carbon $startsAt, Randomizer $random): PtAppointment
    {
        $createdAt = $startsAt->copy()->subDays(2)->min(now());

        return (new PtAppointment)->forceFill([
            'member_id' => $member->id,
            'trainer_id' => $member->currentAssignment->trainer_id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(self::MINUTES),
            'note' => self::MARK.self::FOCUS[$random->getInt(0, count(self::FOCUS) - 1)],
            'created_by' => $this->admin,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function close(PtAppointment $appointment, PtAppointmentStatus $status, int $actor, array $extra): void
    {
        $appointment->forceFill([
            ...$extra,
            'status' => $status,
            'closed_by' => $actor,
            'closed_at' => $appointment->ends_at,
            'updated_at' => $appointment->ends_at,
        ])->save();
    }

    private function demo()
    {
        return PtAppointment::query()->where('note', 'like', self::MARK.'%');
    }

    private function remove(): int
    {
        [$appointments, $records] = DB::transaction(function () {
            $recordIds = $this->demo()->whereNotNull('pt_session_record_id')->pluck('pt_session_record_id');
            $appointments = $this->demo()->delete();

            return [$appointments, PtSessionRecord::query()->whereKey($recordIds)->delete()];
        });

        $this->info("Đã xóa {$appointments} lịch PT demo và trả lại {$records} buổi.");

        return self::SUCCESS;
    }
}
