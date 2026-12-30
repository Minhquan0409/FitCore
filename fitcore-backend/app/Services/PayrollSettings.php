<?php

namespace App\Services;

use App\Models\GymClass;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Tham số lương: giá trị Admin đã lưu trong bảng settings đè lên mặc định ở config/payroll.php. */
class PayrollSettings
{
    private const PREFIX = 'payroll.';

    public function __construct(private ActivityLogger $activity) {}

    /** @return array{base_salary: int, allowance: int, pt_rate: int, attendance_bonus: int, late_deduction: int} */
    public function all(): array
    {
        $defaults = config('payroll.defaults');
        $stored = Setting::query()
            ->whereIn('key', array_map(fn (string $key) => self::PREFIX.$key, array_keys($defaults)))
            ->pluck('value', 'key');

        return collect($defaults)
            ->map(fn (int $default, string $key) => (int) ($stored[self::PREFIX.$key] ?? $default))
            ->all();
    }

    public function ptRate(): int
    {
        return $this->all()['pt_rate'];
    }

    /** Lưu bộ môn; đổi đơn giá thì ghi nhật ký. Buổi đã có đơn giá giữ nguyên, buổi còn trống được điền. */
    public function saveClass(GymClass $class, User $actor): void
    {
        DB::transaction(function () use ($class, $actor) {
            $changes = $class->exists ? $this->activity->diff($class, ['teaching_fee', 'on_time_bonus']) : [];
            $class->save();

            if ($class->teaching_fee !== null) {
                $class->sessions()->whereNull('teaching_fee')->whereNull('payroll_id')
                    ->update(['teaching_fee' => $class->teaching_fee, 'on_time_bonus' => $class->on_time_bonus]);
            }

            if ($changes) {
                $this->activity->record('gym_class.rate_changed', $class, $changes, $actor);
            }
        });
    }

    /** Chỉ các giá trị thực sự đổi được lưu và ghi nhật ký. */
    public function update(array $values, User $actor): void
    {
        DB::transaction(function () use ($values, $actor) {
            $current = $this->all();
            $changed = array_filter(
                array_intersect_key(array_map(intval(...), $values), $current),
                fn (int $value, string $key) => $value !== $current[$key],
                ARRAY_FILTER_USE_BOTH,
            );

            if ($changed === []) {
                return;
            }

            foreach ($changed as $key => $value) {
                Setting::updateOrCreate(['key' => self::PREFIX.$key], ['value' => (string) $value]);
            }

            $this->activity->record('payroll.settings_updated', changes: [
                'before' => array_intersect_key($current, $changed),
                'after' => $changed,
            ], actor: $actor);
        });
    }
}
