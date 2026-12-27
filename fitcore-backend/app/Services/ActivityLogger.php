<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Ghi nhật ký thao tác. Gọi trong cùng transaction với thao tác để thao tác thất bại thì không còn log.
 * Không bao giờ đưa mật khẩu, hash hay token vào changes.
 */
class ActivityLogger
{
    /** Dữ liệu cá nhân nhạy cảm: chỉ ghi là đã đổi, không lưu nội dung. */
    private const PRIVATE_FIELDS = ['address', 'emergency_contact', 'date_of_birth'];

    /** actor bỏ trống thì lấy người đang đăng nhập; không có ai đăng nhập là "Hệ thống". */
    public function record(string $action, ?Model $subject = null, array $changes = [], ?User $actor = null): void
    {
        ActivityLog::create([
            'user_id' => ($actor ?? Auth::user())?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'changes' => $changes ?: null,
        ]);
    }

    /**
     * Giá trị trước và sau của những trường thực sự đổi. Gọi sau fill() và trước save().
     *
     * @param  list<string>  $fields  chỉ các trường này được ghi
     * @return array{before?: array, after?: array} rỗng khi không có gì đổi
     */
    public function diff(Model $model, array $fields): array
    {
        $changed = array_values(array_intersect($fields, array_keys($model->getDirty())));

        if ($changed === []) {
            return [];
        }

        $before = $after = [];

        foreach ($changed as $field) {
            if (in_array($field, self::PRIVATE_FIELDS, true)) {
                [$before[$field], $after[$field]] = ['(không lưu)', '(đã thay đổi)'];

                continue;
            }

            $before[$field] = $this->plain($model->getOriginal($field));
            $after[$field] = $this->plain($model->getAttribute($field));
        }

        return ['before' => $before, 'after' => $after];
    }

    private function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            // Cột chỉ có ngày (giờ 00:00) lưu dạng Y-m-d.
            $value instanceof DateTimeInterface => $value->format('His') === '000000' ? $value->format('Y-m-d') : $value->format(DATE_ATOM),
            default => $value,
        };
    }
}
