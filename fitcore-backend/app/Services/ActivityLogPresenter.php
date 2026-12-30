<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\CatalogStatus;
use App\Enums\Gender;
use App\Enums\PlanCategory;
use App\Enums\Role;
use App\Enums\TrainerAttendanceStatus;
use App\Events\ClassBookingCancelled;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\ProgressRecord;
use App\Models\PtAppointment;
use App\Models\PtSchedule;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\User;
use App\Support\ActivityCatalog;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Đổi các dòng nhật ký (mỗi loại lưu changes một kiểu) thành một dạng chung để hiển thị.
 * Số truy vấn không phụ thuộc số dòng.
 */
class ActivityLogPresenter
{
    private const FIELDS = [
        'name' => 'Họ tên', 'email' => 'Email', 'phone' => 'Số điện thoại', 'role' => 'Vai trò', 'status' => 'Trạng thái',
        'gender' => 'Giới tính', 'date_of_birth' => 'Ngày sinh', 'address' => 'Địa chỉ', 'emergency_contact' => 'Liên hệ khẩn cấp',
        'joined_at' => 'Ngày tham gia', 'specialization' => 'Chuyên môn', 'experience_years' => 'Số năm kinh nghiệm', 'bio' => 'Giới thiệu',
        'trainer' => 'Huấn luyện viên', 'trainer_id' => 'Huấn luyện viên', 'code' => 'Mã gói', 'category' => 'Loại gói',
        'price' => 'Giá', 'duration_days' => 'Thời hạn (ngày)', 'pt_sessions' => 'Số buổi PT', 'gym_class_id' => 'Bộ môn',
        'benefits' => 'Quyền lợi', 'description' => 'Mô tả', 'starts_at' => 'Bắt đầu', 'ends_at' => 'Kết thúc',
        'room' => 'Phòng', 'capacity' => 'Sức chứa', 'recorded_on' => 'Ngày đo', 'weight_kg' => 'Cân nặng (kg)',
        'height_cm' => 'Chiều cao (cm)', 'body_fat_pct' => 'Tỷ lệ mỡ (%)', 'muscle_mass_kg' => 'Khối lượng cơ (kg)',
        'chest_cm' => 'Vòng ngực (cm)', 'waist_cm' => 'Vòng eo (cm)', 'hip_cm' => 'Vòng hông (cm)',
        'training_result' => 'Kết quả tập', 'note' => 'Ghi chú', 'checked_out_at' => 'Giờ ra',
        'audience' => 'Người nhận', 'recipients' => 'Số người nhận', 'title' => 'Tiêu đề',
        'work_days' => 'Ngày công', 'late_days' => 'Ngày muộn', 'absent_days' => 'Ngày vắng', 'standard_days' => 'Ngày công chuẩn',
        'base_salary' => 'Lương cơ bản', 'allowance' => 'Phụ cấp', 'pt_rate' => 'Đơn giá buổi PT',
        'attendance_bonus' => 'Thưởng chuyên cần', 'late_deduction' => 'Giảm mỗi ngày muộn',
        'teaching_fee' => 'Tiền dạy', 'on_time_bonus' => 'Thưởng đúng giờ', 'trainer_late' => 'Đến muộn',
        'pay_excluded_reason' => 'Lý do không tính lương',
        'work_status' => 'Chấm công', 'work_date' => 'Ngày', 'marked' => 'Số người',
    ];

    private const AUDIENCES = [
        'members' => 'Hội viên', 'trainers' => 'Huấn luyện viên', 'everyone' => 'Tất cả',
        'assigned' => 'Hội viên đang phụ trách', 'selected' => 'Hội viên được chọn',
    ];

    private const CANCEL_CAUSES = [
        ClassBookingCancelled::BY_MEMBER => 'Hội viên tự hủy',
        ClassBookingCancelled::BY_STAFF => 'Quản trị viên hủy',
        ClassBookingCancelled::BY_SUBSCRIPTION => 'Gói tập không còn hiệu lực',
    ];

    /** @var Collection<int, string> */
    private Collection $trainers;

    /** @var Collection<int, string> */
    private Collection $classes;

    /** @var Collection<int, Member> */
    private Collection $members;

    /**
     * @param  EloquentCollection<int, ActivityLog>  $logs
     * @return list<array>
     */
    public function present(EloquentCollection $logs): array
    {
        $logs->load(['user', 'subject' => fn (MorphTo $subject) => $subject->morphWith([
            Attendance::class => ['member.user'],
            ClassBooking::class => ['member.user', 'session.gymClass'],
            ClassSession::class => ['gymClass'],
            Member::class => ['user'],
            PayrollItem::class => ['payroll', 'trainer.user'],
            Payment::class => ['member.user'],
            ProgressRecord::class => ['member.user'],
            PtAppointment::class => ['member.user'],
            PtSchedule::class => ['member.user'],
            PtSessionRecord::class => ['member.user'],
            Subscription::class => ['member.user'],
            Trainer::class => ['user'],
        ])]);

        $this->loadNames($logs);

        return $logs->map(fn (ActivityLog $log) => $this->row($log))->values()->all();
    }

    private function row(ActivityLog $log): array
    {
        $data = $log->changes ?? [];

        // Dòng sửa buổi học ghi trước ngày 27/12/2026 chỉ có giá trị cũ; không để hiểu nhầm là đã xóa trắng.
        if ($log->action === 'class_session.updated' && ! isset($data['after'])) {
            $data['after'] = array_fill_keys(array_keys($data['before'] ?? []), '(không lưu)');
        }

        $reason = $data['reason'] ?? null;

        if (isset($data['cause'])) {
            $reason = self::CANCEL_CAUSES[$data['cause']] ?? $data['cause'];
        }

        return [
            'id' => $log->id,
            'at' => $log->created_at->toIso8601String(),
            'actor' => $log->user ? ['name' => $log->user->name, 'email' => $log->user->email] : null,
            'action' => $log->action,
            'action_label' => ActivityCatalog::label($log->action),
            'subject' => $this->subject($log),
            'changes' => $this->changes($data, $log->subject_type),
            'reason' => $reason,
            'ip_address' => $log->ip_address,
        ];
    }

    private function subject(ActivityLog $log): ?string
    {
        if ($log->subject_type === null) {
            return null;
        }

        $subject = $log->subject;

        // Bản ghi đã bị xóa (số đo): còn biết được của hội viên nào nhờ changes.
        if ($subject === null) {
            $member = $this->members->get($log->changes['member_id'] ?? 0);

            return trim(($member ? $this->member($member) : '#'.$log->subject_id).' (đã xóa)');
        }

        return match (true) {
            $subject instanceof User => "{$subject->name} ({$subject->email})",
            $subject instanceof Member => $this->member($subject),
            $subject instanceof Trainer => "{$subject->trainer_code} · {$subject->user->name}",
            $subject instanceof MembershipPlan => $subject->name,
            $subject instanceof GymClass => $subject->name,
            $subject instanceof Payroll => "Bảng lương {$subject->label()}",
            $subject instanceof PayrollItem => "Bảng lương {$subject->payroll->label()} · {$subject->trainer->trainer_code} · {$subject->trainer->user->name}",
            $subject instanceof Subscription => "{$subject->plan_name} · {$this->member($subject->member)}",
            $subject instanceof Payment => "{$subject->code} · {$this->member($subject->member)}",
            $subject instanceof Attendance => "Lượt vào {$this->dateTime($subject->checked_in_at)} · {$this->member($subject->member)}",
            $subject instanceof PtAppointment => "Lịch PT {$this->dateTime($subject->starts_at)} · {$this->member($subject->member)}",
            $subject instanceof PtSchedule => "Lịch cố định {$subject->summary()} · {$this->member($subject->member)}",
            $subject instanceof PtSessionRecord => "Buổi PT {$this->dateTime($subject->performed_at)} · {$this->member($subject->member)}",
            $subject instanceof ProgressRecord => "Số đo {$subject->recorded_on->format('d/m/Y')} · {$this->member($subject->member)}",
            $subject instanceof ClassSession => $this->session($subject),
            $subject instanceof ClassBooking => "{$this->session($subject->session)} · {$this->member($subject->member)}",
            default => class_basename($subject).' #'.$subject->getKey(),
        };
    }

    private function member(Member $member): string
    {
        return "{$member->member_code} · {$member->user->name}";
    }

    private function session(ClassSession $session): string
    {
        return "{$session->gymClass->name} {$this->dateTime($session->starts_at)}";
    }

    private function dateTime(CarbonInterface $value): string
    {
        return $value->format('d/m/Y H:i');
    }

    /** @return list<array{label: string, before: ?string, after: ?string}> */
    private function changes(array $data, ?string $subjectType): array
    {
        [$before, $after] = match (true) {
            array_key_exists('before', $data) || array_key_exists('after', $data) => [$data['before'] ?? [], $data['after'] ?? []],
            // Sửa giờ ra lưu dạng {from, to}.
            array_key_exists('to', $data) => [['checked_out_at' => $data['from']], ['checked_out_at' => $data['to']]],
            default => [[], array_intersect_key($data, array_flip(['audience', 'recipients', 'title']))],
        };

        $rows = [];

        foreach (array_keys($before + $after) as $field) {
            $old = $this->value($field, $before[$field] ?? null, $subjectType);
            $new = $this->value($field, $after[$field] ?? null, $subjectType);

            if ($old !== $new) {
                $rows[] = ['label' => self::FIELDS[$field] ?? $field, 'before' => $old, 'after' => $new];
            }
        }

        return $rows;
    }

    private function value(string $field, mixed $value, ?string $subjectType): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'role' => Role::tryFrom($value)?->label() ?? $value,
            // Tài khoản và gói tập cùng lưu active/inactive nhưng nhãn khác nhau.
            'status' => ($subjectType === MembershipPlan::class ? CatalogStatus::tryFrom($value) : AccountStatus::tryFrom($value))?->label() ?? $value,
            'gender' => Gender::tryFrom($value)?->label() ?? $value,
            'category' => PlanCategory::tryFrom($value)?->label() ?? $value,
            'audience' => self::AUDIENCES[$value] ?? $value,
            'trainer_id' => $this->trainers->get($value) ?? "#{$value}",
            'gym_class_id' => $this->classes->get($value) ?? "#{$value}",
            'price', 'base_salary', 'allowance', 'pt_rate', 'attendance_bonus', 'late_deduction', 'teaching_fee', 'on_time_bonus' => number_format((float) $value, 0, ',', '.').' đ',
            'trainer_late' => $value ? 'Có' : 'Không',
            'work_status' => TrainerAttendanceStatus::tryFrom($value)?->label() ?? $value,
            default => $this->text((string) $value),
        };
    }

    /** Ngày và ngày giờ lưu trong JSON được đổi về múi giờ ứng dụng, định dạng Việt Nam. */
    private function text(string $value): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return Carbon::createFromFormat('Y-m-d', $value)->format('d/m/Y');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value)) {
            return $this->dateTime(Carbon::parse($value)->setTimezone(config('app.timezone')));
        }

        return $value;
    }

    /** Nạp một lần tên huấn luyện viên, bộ môn và hội viên mà changes chỉ lưu id. */
    private function loadNames(Collection $logs): void
    {
        $ids = fn (string $field) => $logs
            ->flatMap(fn (ActivityLog $log) => [$log->changes['before'][$field] ?? null, $log->changes['after'][$field] ?? null])
            ->filter()->unique()->values();

        $this->trainers = Trainer::query()->with('user')->findMany($ids('trainer_id'))->mapWithKeys(fn (Trainer $trainer) => [$trainer->id => $trainer->user->name]);
        $this->classes = GymClass::query()->findMany($ids('gym_class_id'))->pluck('name', 'id');
        $this->members = Member::query()->with('user')
            ->findMany($logs->filter(fn (ActivityLog $log) => $log->subject_type !== null && $log->subject === null)->pluck('changes.member_id')->filter()->unique())
            ->keyBy('id');
    }
}
