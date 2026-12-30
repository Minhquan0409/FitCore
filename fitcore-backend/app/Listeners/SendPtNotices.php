<?php

namespace App\Listeners;

use App\Enums\AccountStatus;
use App\Enums\PtAppointmentStatus;
use App\Enums\PtScheduleStatus;
use App\Enums\Role;
use App\Events\PtAbsenceReported;
use App\Events\PtAppointmentCancelled;
use App\Events\PtTrainerSubstituted;
use App\Models\PtAppointment;
use App\Models\Trainer;
use App\Events\PtScheduleRequested;
use App\Events\PtScheduleReviewed;
use App\Models\User;
use App\Notifications\InAppNotification;

/** Thông báo cho huấn luyện viên, Admin và hội viên quanh việc báo nghỉ và lịch cố định. */
class SendPtNotices
{
    public function handlePtAbsenceReported(PtAbsenceReported $event): void
    {
        $appointment = $event->appointment->loadMissing('member.user', 'trainer.user');
        $late = $appointment->status === PtAppointmentStatus::Absent;

        // Buổi dạy thay: huấn luyện viên chính là người sắp xếp buổi bù nên cũng phải biết.
        collect([$appointment->trainer, $appointment->originalTrainer])->filter()->each(
            fn (Trainer $trainer) => $this->tell($trainer->user, 'pt.absence', 'Hội viên báo nghỉ',
                "{$appointment->member->user->name} báo nghỉ buổi {$this->when($appointment)}. "
                .($late ? 'Báo trễ nên tính là vắng.' : 'Cần sắp xếp buổi dạy bù.')),
        );
    }

    /** Người dạy thay cũng cần biết buổi của mình bị hủy. */
    public function handlePtAppointmentCancelled(PtAppointmentCancelled $event): void
    {
        $appointment = $event->appointment;

        if (! $appointment->isSubstituted()) {
            return;
        }

        $this->tell($appointment->trainer->user, 'pt.cancelled', 'Buổi dạy thay bị hủy',
            "Buổi {$this->when($appointment)} của {$appointment->member->user->name} đã bị hủy. Lý do: {$appointment->cancel_reason}");
    }

    public function handlePtTrainerSubstituted(PtTrainerSubstituted $event): void
    {
        $appointment = $event->appointment->loadMissing('member.user', 'trainer.user');
        $trainers = Trainer::query()->with('user')->findMany([$event->previousTrainerId, $event->originalTrainerId])->keyBy('id');
        $original = $trainers[$event->originalTrainerId]->user;
        $new = $appointment->trainer->user;
        $member = $appointment->member->user;
        $session = "buổi {$this->when($appointment)} của {$member->name}";
        $substituted = $appointment->isSubstituted();
        // Lý do chỉ gửi cho huấn luyện viên, không gửi cho hội viên.
        $why = $substituted ? " Lý do: {$appointment->substitute_reason}" : '';

        $this->tell($new, 'pt.substitute', $substituted ? 'Bạn được phân dạy thay' : 'Bạn dạy lại buổi PT',
            $substituted ? "Bạn dạy thay {$session} (huấn luyện viên chính: {$original->name}).{$why}" : "Bạn dạy lại {$session}.");

        if ($event->previousTrainerId !== $event->originalTrainerId) {
            $previous = $trainers[$event->previousTrainerId]->user;
            $this->tell($previous, 'pt.substitute', 'Bạn không còn dạy thay', "Bạn không còn dạy thay {$session}.");
        }

        if ($substituted) {
            $this->tell($original, 'pt.substitute', 'Buổi PT có người dạy thay', ucfirst($session)." do {$new->name} dạy thay.{$why}");
        }

        $member->notify(new InAppNotification('pt.substitute', 'Đổi huấn luyện viên buổi PT',
            "Buổi PT lúc {$this->when($appointment)} do huấn luyện viên {$new->name} dạy".($substituted ? " thay {$original->name}." : ' như cũ.'),
            '/my/pt'));
    }

    public function handlePtScheduleRequested(PtScheduleRequested $event): void
    {
        $schedule = $event->schedule->loadMissing('member.user');

        User::query()->where('role', Role::Admin)->where('status', AccountStatus::Active)->get()
            ->each(fn (User $admin) => $admin->notify(new InAppNotification('pt.schedule_requested', 'Yêu cầu lịch PT cố định',
                "{$schedule->member->user->name} xin lịch {$schedule->summary()}.", '/pt-schedule')));
    }

    public function handlePtScheduleReviewed(PtScheduleReviewed $event): void
    {
        $schedule = $event->schedule->loadMissing('member.user', 'trainer.user');

        if ($schedule->status === PtScheduleStatus::Rejected) {
            $schedule->member->user->notify(new InAppNotification('pt.schedule_rejected', 'Lịch PT cố định bị từ chối',
                "Yêu cầu {$schedule->summary()} không được duyệt. Lý do: {$schedule->reject_reason}", '/my/pt'));

            return;
        }

        $detail = "{$schedule->summary()}, đã xếp {$event->appointments} buổi";

        $schedule->member->user->notify(new InAppNotification('pt.schedule_approved', 'Lịch PT cố định đã được duyệt',
            "{$detail} với huấn luyện viên {$schedule->trainer->user->name}.", '/my/pt'));
        $this->tell($schedule->trainer->user, 'pt.schedule_approved', 'Lịch dạy PT mới', "{$schedule->member->user->name}: {$detail}.");
    }

    /** Thông báo cho huấn luyện viên, mở trang lịch PT. */
    private function tell(User $user, string $kind, string $title, string $body): void
    {
        $user->notify(new InAppNotification($kind, $title, $body, '/pt-schedule'));
    }

    private function when(PtAppointment $appointment): string
    {
        return "{$appointment->starts_at->format('H:i')} ngày {$appointment->starts_at->format('d/m/Y')}";
    }
}
