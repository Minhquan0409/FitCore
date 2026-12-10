<?php

namespace App\Services;

use App\Enums\PlanStatus;
use App\Enums\Role;
use App\Models\Member;
use App\Models\NutritionPlan;
use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vòng đời chung của kế hoạch tập luyện và dinh dưỡng: tạo, sửa, đổi trạng thái. Lớp con chỉ khai báo
 * phần khác nhau (bài tập hay bữa ăn). Mỗi hội viên có tối đa một kế hoạch đang áp dụng mỗi loại;
 * mọi thao tác đi qua khóa tài khoản hội viên nên hai yêu cầu đồng thời không cùng kích hoạt.
 */
abstract class CarePlanService
{
    /** Tên trường của danh sách dòng con trong request, dùng để gắn lỗi. */
    protected string $childField = 'items';

    public function __construct(protected MemberCareGuard $guard) {}

    /** @return class-string<WorkoutPlan|NutritionPlan> */
    abstract protected function planClass(): string;

    abstract protected function children(Model $plan): HasMany;

    /** Cột của một dòng con từ dữ liệu đã validate; $position là thứ tự gửi lên, bắt đầu từ 1. */
    abstract protected function childAttributes(array $row, int $position): array;

    /** Kiểm tra quy tắc nghiệp vụ của các dòng con (ví dụ bài tập còn áp dụng). */
    protected function checkChildren(?Model $plan, array $rows): void {}

    /** Cột ghi khi sửa một dòng con đã có. */
    protected function updatedChildAttributes(Model $child, array $attributes): array
    {
        return $attributes;
    }

    /**
     * Plan mới luôn là bản nháp.
     *
     * @param  array<string, mixed>  $attributes  title, goal, start_date, end_date
     * @param  list<array<string, mixed>>  $rows
     *
     * @throws ValidationException
     */
    public function create(Member $member, User $actor, array $attributes, array $rows): Model
    {
        return DB::transaction(function () use ($member, $actor, $attributes, $rows) {
            $this->guard->lock($member, $actor);
            $this->checkChildren(null, $rows);

            $plan = $this->planClass()::create([
                ...$attributes,
                'member_id' => $member->id,
                'trainer_id' => $actor->hasRole(Role::Trainer) ? $actor->trainer->id : null,
                'created_by' => $actor->id,
                'status' => PlanStatus::Draft,
            ]);
            $this->syncChildren($plan, $rows);

            return $plan;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Kế hoạch đã lưu trữ chỉ để xem.
     *
     * @throws ValidationException
     */
    public function update(Model $plan, User $actor, array $attributes, array $rows): Model
    {
        return DB::transaction(function () use ($plan, $actor, $attributes, $rows) {
            $this->guard->lock($plan->member, $actor);
            $plan = $this->planClass()::query()->lockForUpdate()->findOrFail($plan->id);

            if ($plan->status === PlanStatus::Archived) {
                $this->reject('status', 'Kế hoạch đã lưu trữ, không thể chỉnh sửa.');
            }

            $this->checkChildren($plan, $rows);

            $plan->update($attributes);
            $this->syncChildren($plan, $rows);

            return $plan;
        }, SubscriptionService::ATTEMPTS);
    }

    /** @throws ValidationException */
    public function changeStatus(Model $plan, User $actor, PlanStatus $target): Model
    {
        return DB::transaction(function () use ($plan, $actor, $target) {
            // Cho phép lưu trữ kế hoạch của hội viên đã ngừng hoạt động.
            $this->guard->lock($plan->member, $actor, requireActive: $target !== PlanStatus::Archived);
            $plan = $this->planClass()::query()->lockForUpdate()->findOrFail($plan->id);

            if (! $plan->status->canTransitionTo($target)) {
                $this->reject('status', "Không thể chuyển kế hoạch từ \"{$plan->status->label()}\" sang \"{$target->label()}\".");
            }

            if ($target === PlanStatus::Active) {
                $this->assertActivatable($plan);
            }

            $plan->update(['status' => $target]);

            return $plan;
        }, SubscriptionService::ATTEMPTS);
    }

    private function assertActivatable(Model $plan): void
    {
        if ($plan->end_date !== null && $plan->end_date->lt(today())) {
            $this->reject('status', 'Kế hoạch đã quá ngày kết thúc, hãy sửa ngày trước khi áp dụng.');
        }

        if (! $this->children($plan)->exists()) {
            $this->reject('status', 'Kế hoạch chưa có nội dung nào.');
        }

        $otherActive = $this->planClass()::query()
            ->where('member_id', $plan->member_id)
            ->where('status', PlanStatus::Active)
            ->whereKeyNot($plan->id)
            ->exists();

        if ($otherActive) {
            $this->reject('status', 'Hội viên đang có kế hoạch đang áp dụng. Hãy lưu trữ kế hoạch đó trước.');
        }
    }

    /** Dòng có id được cập nhật, dòng không id được thêm, dòng vắng mặt bị xóa; thứ tự theo vị trí gửi lên. */
    private function syncChildren(Model $plan, array $rows): void
    {
        $existing = $this->children($plan)->get()->keyBy('id');
        $kept = [];

        foreach ($rows as $index => $row) {
            $attributes = $this->childAttributes($row, $index + 1);

            if (isset($row['id'])) {
                $child = $existing->get((int) $row['id']) ?? $this->reject($this->childField, 'Có dòng không thuộc kế hoạch này.');
                $child->update($this->updatedChildAttributes($child, $attributes));
                $kept[] = $child->id;
            } else {
                $kept[] = $this->children($plan)->create($attributes)->id;
            }
        }

        $this->children($plan)->whereNotIn('id', $kept)->delete();
    }

    protected function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
