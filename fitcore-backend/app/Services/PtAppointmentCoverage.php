<?php

namespace App\Services;

use App\Enums\PtAppointmentStatus;
use App\Enums\PtScheduleStatus;
use App\Enums\SubscriptionStatus;
use App\Events\PtAppointmentCancelled;
use App\Models\Member;
use App\Models\PtAppointment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Giữ quy tắc "số lịch đã hẹn không vượt số buổi PT còn lại" và hủy lịch không còn hợp lệ.
 * Mọi method ghi phải gọi bên trong transaction đã khóa tài khoản hội viên.
 */
class PtAppointmentCoverage
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * Lịch không còn buổi để đáp ứng. Xét theo giờ hẹn, mỗi lịch giữ một buổi ở gói hết hạn sớm
     * nhất còn dùng được vào ngày đó, đúng thứ tự mà PtSessionService trừ buổi.
     *
     * @param  Collection<int, PtAppointment>  $appointments  các lịch đang chờ của hội viên, có thể gồm lịch chưa lưu
     * @return Collection<int, PtAppointment>
     */
    public function uncovered(Member $member, Collection $appointments): Collection
    {
        $packages = $member->subscriptions()
            ->where('status', SubscriptionStatus::Active)
            ->whereNotNull('pt_sessions')
            ->withPtUsage()
            ->orderBy('end_date')
            ->orderBy('id')
            ->get();
        $left = $packages->mapWithKeys(fn (Subscription $package) => [$package->id => $package->pt_sessions - $package->ptUsed()])->all();

        return $appointments
            ->sortBy([['starts_at', 'asc'], ['id', 'asc']])
            ->reject(function (PtAppointment $appointment) use ($packages, &$left) {
                $package = $packages->first(fn (Subscription $package) => $left[$package->id] > 0 && $package->isActiveOn($appointment->starts_at));

                if (! $package) {
                    return false;
                }

                $left[$package->id]--;

                return true;
            })
            ->values();
    }

    /** Sau khi số buổi giảm (gói hủy, tạm ngưng, ghi buổi trực tiếp): hủy các lịch tương lai không còn buổi. */
    public function releaseUncovered(Member $member, ?User $actor): void
    {
        $appointments = $member->ptAppointments()->scheduled()->lockForUpdate()->get();

        if ($appointments->isEmpty()) {
            return;
        }

        $this->uncovered($member, $appointments)
            ->filter(fn (PtAppointment $appointment) => ! $appointment->hasStarted())
            ->each(fn (PtAppointment $appointment) => $this->cancel($appointment, 'Không còn đủ buổi PT trong gói.', $actor));
    }

    /** Đổi hoặc kết thúc phân công: hủy mọi lịch tương lai; lịch đã qua giờ giữ lại để Admin xác nhận. */
    public function releaseUpcoming(Member $member, string $reason, ?User $actor = null): void
    {
        // Lịch cố định gắn với huấn luyện viên cũ nên kết thúc theo.
        $member->ptSchedules()->where('status', PtScheduleStatus::Approved)->update(['status' => PtScheduleStatus::Ended]);
        $member->ptSchedules()->where('status', PtScheduleStatus::Pending)->update(['status' => PtScheduleStatus::Rejected, 'reject_reason' => $reason]);

        $member->ptAppointments()
            ->scheduled()
            ->where('starts_at', '>', now())
            ->lockForUpdate()
            ->get()
            ->each(fn (PtAppointment $appointment) => $this->cancel($appointment, $reason, $actor));
    }

    /** Một cách hủy duy nhất: đổi trạng thái, ghi nhật ký, báo hội viên. */
    public function cancel(PtAppointment $appointment, string $reason, ?User $actor = null, bool $notify = true): void
    {
        $appointment->forceFill([
            'status' => PtAppointmentStatus::Cancelled,
            'cancel_reason' => $reason,
            'closed_by' => $actor?->id ?? Auth::id(),
            'closed_at' => now(),
        ])->save();
        $this->activity->record('pt_appointment.cancelled', $appointment, ['reason' => $reason], $actor);

        PtAppointmentCancelled::dispatch($appointment, $notify);
    }
}
