<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SeedsDemoAttendance;
use App\Enums\AccountStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Models\ClassSession;
use App\Models\Payroll;
use App\Models\PtSessionRecord;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\TrainerAttendance;
use App\Models\User;
use App\Services\PayrollService;
use App\Services\TrainerAttendanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Sinh dữ liệu DEMO để trình diễn bảng lương của một tháng đã kết thúc: buổi lớp theo đúng khung giờ
 * đang có, buổi PT trừ vào gói còn hiệu lực trong tháng đó, và chấm công cả tháng. Chừa một ô chưa chấm
 * để thử thao tác chấm.
 *
 * Ghi thẳng vào database nên không gửi thông báo. Buổi PT demo nhận ra bằng mã yêu cầu, buổi lớp và
 * chấm công demo được ghi lại id trong bảng settings.
 *
 * php artisan demo:payroll                  (tháng trước)
 * php artisan demo:payroll --month=2026-11
 * php artisan demo:payroll --remove         (xóa bảng lương của tháng đó và dữ liệu đã sinh)
 */
class SimulateDemoPayroll extends Command
{
    use SeedsDemoAttendance;

    protected $signature = 'demo:payroll {--month= : Tháng YYYY-MM, mặc định tháng trước} {--remove : Xóa dữ liệu demo đã sinh}';

    protected $description = 'Sinh dữ liệu demo cho bảng lương huấn luyện viên (không chạy trên production)';

    private const MARK = 'demo-payroll-';

    private const PT_HOURS = [9, 10, 11, 14, 15, 16];

    /** Số buổi PT tối đa sinh cho mỗi gói, và số buổi luôn chừa lại cho hội viên. */
    private const PT_PER_PACKAGE = 4;

    private const PT_KEEP = 2;

    public function handle(PayrollService $payrolls, TrainerAttendanceService $attendances): int
    {
        if (app()->isProduction()) {
            $this->error('Không được sinh dữ liệu demo trên môi trường production.');

            return self::FAILURE;
        }

        $month = $this->option('month') ?? now()->startOfMonth()->subMonth()->format('Y-m');

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || $month >= now()->format('Y-m')) {
            $this->error('Chỉ sinh được cho tháng đã kết thúc, dạng YYYY-MM.');

            return self::FAILURE;
        }

        return $this->option('remove') ? $this->remove($month) : $this->create($month, $payrolls, $attendances);
    }

    private function create(string $month, PayrollService $payrolls, TrainerAttendanceService $attendances): int
    {
        if (Setting::query()->where('key', $this->key($month))->exists()) {
            $this->info("Tháng {$month} đã có dữ liệu demo. Muốn làm mới thì chạy kèm --remove rồi sinh lại.");

            return self::SUCCESS;
        }

        $admin = User::query()->where('role', Role::Admin)->orderBy('id')->first();
        $payroll = Payroll::query()->where('month', $month)->first();

        if (! $admin) {
            $this->error('Cần ít nhất một tài khoản Admin.');

            return self::FAILURE;
        }

        if ($payroll && ! $payroll->isDraft()) {
            $this->error("Bảng lương {$month} đã duyệt, không thêm dữ liệu vào được.");

            return self::FAILURE;
        }

        [$classes, $records, $days] = DB::transaction(function () use ($month, $admin, $payroll, $payrolls, $attendances) {
            $start = Carbon::createFromFormat('!Y-m', $month);
            $classIds = $this->classSessions($start);
            $records = $this->ptSessions($start);
            $dayIds = $this->seedAttendance($attendances->workingDays($start), $month, $admin, leaveOneBlank: true);
            Setting::create(['key' => $this->key($month), 'value' => json_encode(['classes' => $classIds, 'attendances' => $dayIds])]);

            if (! $payroll) {
                $payrolls->create($month, $attendances->workingDays($start)->count(), $admin);
            }

            return [count($classIds), $records, count($dayIds)];
        });

        $this->info("Đã sinh {$classes} buổi lớp, {$records} buổi PT và {$days} ô chấm công (tháng {$month}).");

        return self::SUCCESS;
    }

    /**
     * Mỗi khung giờ lớp đang có được lặp ba buổi một tuần trong tháng; vài buổi huấn luyện viên đến muộn.
     *
     * @return list<int>
     */
    private function classSessions(Carbon $start): array
    {
        $slots = ClassSession::query()
            ->where('status', ClassSessionStatus::Scheduled)
            ->whereHas('trainer.user', fn ($query) => $query->where('status', AccountStatus::Active))
            ->orderBy('starts_at')
            ->get()
            ->unique(fn (ClassSession $session) => "{$session->gym_class_id}-{$session->trainer_id}-{$session->starts_at->format('H:i')}")
            ->values();
        $random = $this->random("class:{$start->format('Y-m')}");
        $ids = [];

        foreach ($slots as $index => $slot) {
            for ($day = $start->copy(); $day->isSameMonth($start); $day->addDay()) {
                // Khung chẵn học thứ 2, 4, 6; khung lẻ học thứ 3, 5, 7.
                if ($day->dayOfWeekIso === 7 || $day->dayOfWeekIso % 2 === $index % 2) {
                    continue;
                }

                $startsAt = $day->copy()->setTimeFrom($slot->starts_at);
                $busy = ClassSession::query()->where('trainer_id', $slot->trainer_id)->where('starts_at', $startsAt)->exists();

                if ($busy) {
                    continue;
                }

                $session = ClassSession::create([
                    'gym_class_id' => $slot->gym_class_id,
                    'trainer_id' => $slot->trainer_id,
                    'starts_at' => $startsAt,
                    'ends_at' => $startsAt->copy()->addHour(),
                    'room' => $slot->room,
                    'capacity' => $slot->capacity,
                    'status' => ClassSessionStatus::Scheduled,
                ]);

                if ($random->getInt(1, 100) <= 8) {
                    $session->forceFill(['trainer_late' => true])->save();
                }

                $ids[] = $session->id;
            }
        }

        return $ids;
    }

    /** Buổi PT trừ vào gói có hiệu lực trong tháng, tính cho huấn luyện viên đang phụ trách hội viên. */
    private function ptSessions(Carbon $start): int
    {
        $end = $start->copy()->endOfMonth();
        $packages = Subscription::query()
            ->whereNotNull('pt_sessions')
            ->where('status', SubscriptionStatus::Active)
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start)
            ->whereHas('member.currentAssignment')
            ->with('member.currentAssignment.trainer')
            ->withPtUsage()
            ->orderBy('id')
            ->get();
        $taken = [];
        $count = 0;

        foreach ($packages as $package) {
            $member = $package->member;
            $trainer = $member->currentAssignment->trainer;
            $scheduled = $member->ptAppointments()->scheduled()->count();
            $free = $package->pt_sessions - $package->ptUsed() - $scheduled - self::PT_KEEP;

            if ($free <= 0) {
                continue;
            }

            $random = $this->random("pt:{$start->format('Y-m')}:{$package->id}");
            $from = $package->start_date->copy()->max($start);
            $to = $package->end_date->copy()->min($end);
            $days = Collection::times((int) $from->diffInDays($to->copy()->startOfDay()) + 1, fn (int $offset) => $from->copy()->addDays($offset - 1));
            $wanted = min($free, $random->getInt(2, self::PT_PER_PACKAGE));

            foreach ($random->shuffleArray($days->all()) as $day) {
                if ($wanted === 0) {
                    break;
                }

                foreach ($random->shuffleArray(self::PT_HOURS) as $hour) {
                    $slot = "{$trainer->id}:{$day->toDateString()}:{$hour}";

                    if (isset($taken[$slot]) || isset($taken["m{$member->id}:{$day->toDateString()}"])) {
                        continue;
                    }

                    $at = $day->copy()->setTime($hour, 0);
                    (new PtSessionRecord)->forceFill([
                        'subscription_id' => $package->id,
                        'member_id' => $member->id,
                        'trainer_id' => $trainer->id,
                        'performed_at' => $at,
                        'idempotency_key' => self::MARK."{$package->id}-{$at->format('YmdH')}",
                        'recorded_by' => $trainer->user_id,
                        'created_at' => $at,
                        'updated_at' => $at,
                    ])->save();

                    $taken[$slot] = $taken["m{$member->id}:{$day->toDateString()}"] = true;
                    $wanted--;
                    $count++;
                    break;
                }
            }
        }

        return $count;
    }

    private function remove(string $month): int
    {
        $marker = Setting::query()->where('key', $this->key($month))->first();

        if (! $marker) {
            $this->info("Tháng {$month} không có dữ liệu demo.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($month, $marker) {
            if ($payroll = Payroll::query()->where('month', $month)->first()) {
                PtSessionRecord::query()->where('payroll_id', $payroll->id)->update(['payroll_id' => null]);
                PtSessionRecord::query()->where('deducted_payroll_id', $payroll->id)->update(['deducted_payroll_id' => null]);
                ClassSession::query()->where('payroll_id', $payroll->id)->update(['payroll_id' => null]);
                $payroll->items()->delete();
                $payroll->delete();
            }

            $start = Carbon::createFromFormat('!Y-m', $month);
            PtSessionRecord::query()
                ->where('idempotency_key', 'like', self::MARK.'%')
                ->whereBetween('performed_at', [$start, $start->copy()->endOfMonth()])
                ->delete();
            $ids = json_decode($marker->value, true);
            ClassSession::query()->whereKey($ids['classes'])->whereDoesntHave('bookings')->delete();
            TrainerAttendance::query()->whereKey($ids['attendances'])->delete();
            $marker->delete();
        });

        $this->info("Đã xóa bảng lương và dữ liệu demo tháng {$month}.");

        return self::SUCCESS;
    }

    private function key(string $month): string
    {
        return "demo.payroll.{$month}";
    }

    private function random(string $key): Randomizer
    {
        return new Randomizer(new Mt19937(crc32("payroll:{$key}")));
    }
}
