<?php

namespace App\Listeners;

use App\Events\ClassBooked;
use App\Events\ClassBookingCancelled;
use App\Events\ClassSessionCancelled;
use App\Events\MembershipActivated;
use App\Events\MembershipExpired;
use App\Events\PaymentCompleted;
use App\Events\PtAppointmentCancelled;
use App\Events\PtAppointmentScheduled;
use App\Events\PtSessionRecorded;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\PtAppointment;
use App\Models\User;
use App\Notifications\InAppNotification;

/**
 * Thông báo nội bộ cho hội viên khi có sự kiện nghiệp vụ. Chạy đồng bộ sau khi transaction commit;
 * thông báo chỉ là phản ứng phụ nên không nằm trong quy trình nghiệp vụ chính.
 * Laravel tự nhận các method handle* theo kiểu của tham số.
 */
class SendMemberNotices
{
    public function handlePaymentCompleted(PaymentCompleted $event): void
    {
        $payment = $event->payment;
        $amount = number_format((float) $payment->amount, 0, ',', '.');

        $this->send($payment->member, 'payment.completed', 'Thanh toán thành công',
            "Giao dịch {$payment->code} số tiền {$amount} đ đã được ghi nhận.", '/my/membership');
    }

    public function handleMembershipActivated(MembershipActivated $event): void
    {
        $subscription = $event->subscription;

        $this->send($subscription->member, 'membership.activated', 'Gói tập đã được kích hoạt',
            sprintf('%s có hiệu lực từ %s đến %s.', $subscription->plan_name, $subscription->start_date->format('d/m/Y'), $subscription->end_date->format('d/m/Y')),
            '/my/membership');
    }

    public function handleMembershipExpired(MembershipExpired $event): void
    {
        $subscription = $event->subscription;

        $this->send($subscription->member, 'membership.expired', 'Gói tập đã hết hạn',
            sprintf('%s đã hết hạn vào ngày %s. Hãy gia hạn để tiếp tục tập luyện.', $subscription->plan_name, $subscription->end_date->format('d/m/Y')),
            '/my/membership');
    }

    public function handleClassBooked(ClassBooked $event): void
    {
        $booking = $event->booking;

        $this->send($booking->member, 'class.booked', 'Đặt chỗ thành công',
            'Bạn đã đặt chỗ '.$this->describe($booking->session).'.', '/my/classes');
    }

    public function handleClassBookingCancelled(ClassBookingCancelled $event): void
    {
        // Hội viên tự hủy thì đã biết, không cần báo lại.
        if ($event->cause === ClassBookingCancelled::BY_MEMBER) {
            return;
        }

        $booking = $event->booking;
        $why = $event->cause === ClassBookingCancelled::BY_SUBSCRIPTION
            ? 'vì gói bộ môn không còn hiệu lực'
            : 'bởi quản trị viên';

        $this->send($booking->member, 'class.booking_cancelled', 'Chỗ đã đặt bị hủy',
            'Chỗ '.$this->describe($booking->session)." đã bị hủy {$why}.", '/my/classes');
    }

    public function handleClassSessionCancelled(ClassSessionCancelled $event): void
    {
        $description = $this->describe($event->session);

        Member::query()->with('user')->whereKey($event->memberIds)->get()->each(
            fn (Member $member) => $this->send($member, 'class.session_cancelled', 'Buổi học bị hủy',
                "Buổi {$description} đã bị hủy. Lý do: {$event->reason}", '/my/classes'),
        );
    }

    public function handlePtAppointmentScheduled(PtAppointmentScheduled $event): void
    {
        $appointment = $event->appointment->loadMissing('member.user', 'trainer.user');

        $this->send($appointment->member, 'pt.scheduled', 'Đã đặt lịch PT',
            'Bạn có buổi PT lúc '.$this->describeAppointment($appointment).'.', '/my/pt');
    }

    public function handlePtAppointmentCancelled(PtAppointmentCancelled $event): void
    {
        if (! $event->notifyMember) {
            return;
        }

        $appointment = $event->appointment->loadMissing('member.user', 'trainer.user');

        $this->send($appointment->member, 'pt.cancelled', 'Lịch PT bị hủy',
            'Buổi PT lúc '.$this->describeAppointment($appointment)." đã bị hủy. Lý do: {$appointment->cancel_reason}", '/my/pt');
    }

    public function handlePtSessionRecorded(PtSessionRecorded $event): void
    {
        $record = $event->record->loadMissing('member.user', 'trainer.user', 'subscription', 'appointment');
        $trainer = $record->trainer ? ' với huấn luyện viên '.$record->trainer->user->name : '';
        $body = $record->isMissed()
            ? 'Bạn vắng hoặc báo nghỉ trễ buổi tập lúc %s ngày %s%s nên bị trừ 1 buổi trong %s.'
            : 'Buổi tập lúc %s ngày %s%s đã được trừ vào %s. Nếu bạn không tập buổi này, hãy báo quầy lễ tân.';

        $this->send($record->member, 'pt.deducted', 'Đã trừ 1 buổi PT',
            sprintf($body, $record->performed_at->format('H:i'), $record->performed_at->format('d/m/Y'), $trainer, $record->subscription->plan_name),
            '/my/pt');
    }

    private function describeAppointment(PtAppointment $appointment): string
    {
        return sprintf('%s ngày %s với huấn luyện viên %s', $appointment->starts_at->format('H:i'), $appointment->starts_at->format('d/m/Y'), $appointment->trainer->user->name);
    }

    private function describe(ClassSession $session): string
    {
        $session->loadMissing('gymClass');

        return sprintf('%s lúc %s ngày %s', $session->gymClass->name, $session->starts_at->format('H:i'), $session->starts_at->format('d/m/Y'));
    }

    private function send(Member $member, string $kind, string $title, string $body, string $link): void
    {
        /** @var User $user */
        $user = $member->user;
        $user->notify(new InAppNotification($kind, $title, $body, $link));
    }
}
