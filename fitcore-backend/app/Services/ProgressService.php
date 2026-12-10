<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\ProgressRecord;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Số đo do Admin và huấn luyện viên phụ trách thêm, sửa, xóa. Hội viên mới đo thì thêm bản ghi mới,
 * không ghi đè bản cũ. Mỗi lần sửa hoặc xóa lưu giá trị cũ vào activity_logs để còn truy vết.
 */
class ProgressService
{
    /** Cột được ghi vết khi sửa hoặc xóa. */
    private const TRACKED = ['recorded_on', 'weight_kg', 'height_cm', 'body_fat_pct', 'muscle_mass_kg', 'chest_cm', 'waist_cm', 'hip_cm', 'training_result', 'note'];

    public function __construct(private MemberCareGuard $guard) {}

    /** @throws ValidationException */
    public function record(Member $member, User $actor, array $attributes): ProgressRecord
    {
        return DB::transaction(function () use ($member, $actor, $attributes) {
            $this->guard->lock($member, $actor);

            return ProgressRecord::create([...$attributes, 'member_id' => $member->id, 'recorded_by' => $actor->id]);
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Sửa số đo nhập sai. Hội viên đã ngừng hoạt động vẫn được sửa để chỉnh lại hồ sơ.
     *
     * @throws ValidationException
     */
    public function update(ProgressRecord $record, User $actor, array $attributes): ProgressRecord
    {
        return DB::transaction(function () use ($record, $actor, $attributes) {
            $this->guard->lock($record->member, $actor, requireActive: false);
            $record = ProgressRecord::query()->lockForUpdate()->findOrFail($record->id);

            $before = $this->snapshot($record);
            $record->update($attributes);

            $this->log($record, $actor, 'progress.updated', ['before' => $before, 'after' => $this->snapshot($record)]);

            return $record;
        }, SubscriptionService::ATTEMPTS);
    }

    /** @throws ValidationException */
    public function delete(ProgressRecord $record, User $actor): void
    {
        DB::transaction(function () use ($record, $actor) {
            $this->guard->lock($record->member, $actor, requireActive: false);
            $record = ProgressRecord::query()->lockForUpdate()->findOrFail($record->id);

            $this->log($record, $actor, 'progress.deleted', ['before' => $this->snapshot($record)]);
            $record->delete();
        }, SubscriptionService::ATTEMPTS);
    }

    private function snapshot(ProgressRecord $record): array
    {
        return collect(self::TRACKED)
            ->mapWithKeys(fn (string $field) => [$field => $record->{$field} instanceof DateTimeInterface ? $record->{$field}->format('Y-m-d') : $record->{$field}])
            ->all();
    }

    private function log(ProgressRecord $record, User $actor, string $action, array $changes): void
    {
        ActivityLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'subject_type' => ProgressRecord::class,
            'subject_id' => $record->id,
            'changes' => ['member_id' => $record->member_id, ...$changes],
        ]);
    }
}
