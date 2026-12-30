<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SeedsDemoAttendance;
use App\Enums\PayrollStatus;
use App\Enums\Role;
use App\Models\Payroll;
use App\Models\Setting;
use App\Models\TrainerAttendance;
use App\Models\User;
use App\Services\TrainerAttendanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sinh dữ liệu DEMO cho bảng chấm công của nhiều tháng, đến hết hôm nay. Không tạo bảng lương, buổi
 * lớp hay buổi PT. Ô đã chấm được giữ nguyên; tháng đã duyệt lương hoặc đã có dữ liệu demo:payroll
 * thì bỏ qua. Id các ô đã sinh được ghi trong bảng settings để xóa đúng phần demo.
 *
 * php artisan demo:timesheet                               (6 tháng trước đến tháng này)
 * php artisan demo:timesheet --from=2026-06 --to=2026-12
 * php artisan demo:timesheet --remove
 */
class SimulateDemoTimesheet extends Command
{
    use SeedsDemoAttendance;

    protected $signature = 'demo:timesheet {--from= : Tháng đầu YYYY-MM} {--to= : Tháng cuối YYYY-MM, mặc định tháng này} {--remove : Xóa các ô chấm công demo đã sinh}';

    protected $description = 'Sinh dữ liệu demo cho bảng chấm công huấn luyện viên (không chạy trên production)';

    private const KEY = 'demo.timesheet';

    public function handle(TrainerAttendanceService $attendances): int
    {
        if (app()->isProduction()) {
            $this->error('Không được sinh dữ liệu demo trên môi trường production.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            return $this->remove();
        }

        $current = now()->format('Y-m');
        $from = $this->option('from') ?? now()->startOfMonth()->subMonths(6)->format('Y-m');
        $to = $this->option('to') ?? $current;
        $valid = fn (string $month) => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month);

        if (! $valid($from) || ! $valid($to) || $from > $to || $to > $current) {
            $this->error('Khoảng tháng không hợp lệ: dạng YYYY-MM, --from không sau --to và --to không quá tháng này.');

            return self::FAILURE;
        }

        $admin = User::query()->where('role', Role::Admin)->orderBy('id')->first();

        if (! $admin) {
            $this->error('Cần ít nhất một tài khoản Admin.');

            return self::FAILURE;
        }

        $total = DB::transaction(function () use ($from, $to, $admin, $attendances) {
            $ids = [];

            for ($start = Carbon::createFromFormat('!Y-m', $from); $start->format('Y-m') <= $to; $start->addMonth()) {
                $month = $start->format('Y-m');

                if ($this->isApproved($month)) {
                    $this->line("Tháng {$month}: bỏ qua vì lương đã duyệt.");

                    continue;
                }

                if (Setting::query()->where('key', "demo.payroll.{$month}")->exists()) {
                    $this->line("Tháng {$month}: giữ nguyên dữ liệu của demo:payroll.");

                    continue;
                }

                $dates = $attendances->workingDays($start)->filter(fn (string $date) => $date <= today()->toDateString())->values();
                $created = $this->seedAttendance($dates, $month, $admin);
                $this->line("Tháng {$month}: ".count($created).' ô.');
                $ids = [...$ids, ...$created];
            }

            if ($ids !== []) {
                $this->save([...$this->recorded(), ...$ids]);
            }

            return count($ids);
        });

        $this->info("Đã sinh {$total} ô chấm công.");

        return self::SUCCESS;
    }

    /** Ô thuộc tháng đã duyệt lương được giữ lại để bảng lương vẫn khớp với chấm công. */
    private function remove(): int
    {
        [$deleted, $kept] = DB::transaction(function () {
            $records = TrainerAttendance::query()->whereKey($this->recorded())->get();
            [$locked, $open] = $records->partition(fn (TrainerAttendance $item) => $this->isApproved($item->work_date->format('Y-m')));

            TrainerAttendance::query()->whereKey($open->modelKeys())->delete();
            $this->save($locked->modelKeys());

            return [$open->count(), $locked->count()];
        });

        $this->info("Đã xóa {$deleted} ô chấm công demo.");

        if ($kept > 0) {
            $this->warn("Còn {$kept} ô thuộc tháng đã duyệt lương nên được giữ lại.");
        }

        return self::SUCCESS;
    }

    private function isApproved(string $month): bool
    {
        return Payroll::query()->where('month', $month)->where('status', PayrollStatus::Approved)->exists();
    }

    /** @return list<int> */
    private function recorded(): array
    {
        return json_decode(Setting::query()->where('key', self::KEY)->value('value') ?? '[]', true);
    }

    private function save(array $ids): void
    {
        $ids === []
            ? Setting::query()->where('key', self::KEY)->delete()
            : Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => json_encode($ids)]);
    }
}
