<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Events\ClassSessionCancelled;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\PtAppointment;
use App\Models\Trainer;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lịch buổi học do Admin quản lý. Khóa dòng huấn luyện viên và quét khoảng thời gian trùng
 * (khóa khoảng của InnoDB) nên hai Admin không tạo được hai buổi chồng giờ cùng lúc.
 */
class ClassSessionService
{
    /** Trường mà buổi đã có người đặt không được đổi, vì sẽ làm sai điều kiện đặt chỗ của họ. */
    private const LOCKED_WITH_BOOKINGS = ['gym_class_id', 'trainer_id', 'starts_at', 'ends_at'];

    public function __construct(private ActivityLogger $activity) {}

    /**
     * @param  array{gym_class_id: int, trainer_id: int, starts_at: CarbonInterface, ends_at: CarbonInterface, room: ?string, capacity: int}  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, User $actor): ClassSession
    {
        return DB::transaction(function () use ($data, $actor) {
            $this->validateSchedule($data);
            $this->validateResources($data);

            $session = ClassSession::create($data);
            $session->logs()->create(['user_id' => $actor->id, 'action' => 'class_session.created']);

            return $session;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Buổi đã có người đặt chỉ đổi được phòng và sức chứa (không thấp hơn số chỗ đã đặt).
     * Muốn đổi giờ, bộ môn hoặc huấn luyện viên thì hủy buổi và tạo buổi mới.
     *
     * @throws ValidationException
     */
    public function update(ClassSession $session, array $data, User $actor): ClassSession
    {
        return DB::transaction(function () use ($session, $data, $actor) {
            $session = ClassSession::query()->lockForUpdate()->findOrFail($session->id);

            if (! $session->isOpen()) {
                $this->reject('session', 'Chỉ sửa được buổi học chưa bắt đầu và chưa bị hủy.');
            }

            $booked = $this->bookedCount($session);

            if ($booked > 0) {
                foreach (self::LOCKED_WITH_BOOKINGS as $field) {
                    if ($this->differs($session->{$field}, $data[$field])) {
                        $this->reject($field, 'Buổi học đã có người đặt, không đổi được trường này. Hãy hủy buổi và tạo buổi mới.');
                    }
                }
            }

            if ($data['capacity'] < $booked) {
                $this->reject('capacity', "Sức chứa không được thấp hơn số chỗ đã đặt ({$booked}).");
            }

            $this->validateSchedule($data);
            $this->validateResources($data, $session);

            $tracked = ['gym_class_id', 'trainer_id', 'starts_at', 'ends_at', 'room', 'capacity'];
            $before = $session->only($tracked);
            $session->update($data);
            $session->logs()->create(['user_id' => $actor->id, 'action' => 'class_session.updated', 'changes' => ['before' => $before, 'after' => $session->only($tracked)]]);

            return $session;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Hủy buổi học chưa bắt đầu; mọi chỗ đang giữ bị hủy theo và hội viên được báo.
     *
     * @throws ValidationException
     */
    public function cancel(ClassSession $session, string $reason, User $actor): ClassSession
    {
        return DB::transaction(function () use ($session, $reason, $actor) {
            $session = ClassSession::query()->lockForUpdate()->findOrFail($session->id);

            if (! $session->isOpen()) {
                $this->reject('reason', 'Chỉ hủy được buổi học chưa bắt đầu và chưa bị hủy.');
            }

            $bookings = $session->bookings()->where('status', BookingStatus::Booked)->lockForUpdate()->get();

            foreach ($bookings as $booking) {
                $booking->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()])->save();
            }

            $session->update(['status' => ClassSessionStatus::Cancelled]);
            $session->logs()->create(['user_id' => $actor->id, 'action' => 'class_session.cancelled', 'changes' => ['reason' => $reason]]);

            ClassSessionCancelled::dispatch($session, $bookings->pluck('member_id')->all(), $reason);

            return $session;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Đánh dấu huấn luyện viên đến muộn hoặc buổi không được tính lương. Chỉ buổi đã bắt đầu, chưa hủy
     * và chưa nằm trong bảng lương đã duyệt.
     *
     * @param  array{trainer_late: bool, pay_excluded_reason: ?string}  $data
     *
     * @throws ValidationException
     */
    public function markPay(ClassSession $session, array $data, User $actor): ClassSession
    {
        return DB::transaction(function () use ($session, $data, $actor) {
            $session = ClassSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($session->status !== ClassSessionStatus::Scheduled || $session->starts_at->isFuture()) {
                $this->reject('session', 'Chỉ chấm được buổi đã bắt đầu và không bị hủy.');
            }

            if ($session->payroll_id !== null) {
                $this->reject('session', 'Buổi này đã nằm trong bảng lương đã duyệt.');
            }

            $session->forceFill($data);

            if ($changes = $this->activity->diff($session, ['trainer_late', 'pay_excluded_reason'])) {
                $session->save();
                $this->activity->record('class_session.pay_marked', $session, $changes, $actor);
            }

            return $session;
        }, SubscriptionService::ATTEMPTS);
    }

    public function bookedCount(ClassSession $session): int
    {
        return $session->bookings()->where('status', BookingStatus::Booked)->count();
    }

    /** Buổi học phải ở trong tương lai, trong một ngày và trong giờ mở cửa. */
    private function validateSchedule(array $data): void
    {
        $startsAt = $data['starts_at'];
        $endsAt = $data['ends_at'];

        if ($startsAt->isPast()) {
            $this->reject('starts_at', 'Giờ bắt đầu phải ở tương lai.');
        }

        if ($endsAt->lte($startsAt) || ! $startsAt->isSameDay($endsAt)) {
            $this->reject('ends_at', 'Giờ kết thúc phải sau giờ bắt đầu và cùng ngày.');
        }

        if ($startsAt->format('H:i') < config('gym.opens_at') || $endsAt->format('H:i') > config('gym.closes_at')) {
            $this->reject('starts_at', sprintf('Buổi học phải nằm trong giờ mở cửa %s–%s.', config('gym.opens_at'), config('gym.closes_at')));
        }
    }

    /** Bộ môn, huấn luyện viên hợp lệ và không trùng lịch huấn luyện viên hoặc phòng. */
    private function validateResources(array $data, ?ClassSession $current = null): void
    {
        $trainer = Trainer::query()->with('user')->lockForUpdate()->findOrFail($data['trainer_id']);
        $class = GymClass::query()->findOrFail($data['gym_class_id']);

        // Giữ nguyên bộ môn hoặc huấn luyện viên cũ thì không bắt buộc còn áp dụng (buổi đã có từ trước).
        if ($class->status !== CatalogStatus::Active && $current?->gym_class_id !== $class->id) {
            $this->reject('gym_class_id', 'Bộ môn đã ngừng áp dụng.');
        }

        if (! $trainer->user->isActive() && $current?->trainer_id !== $trainer->id) {
            $this->reject('trainer_id', 'Huấn luyện viên đã ngừng hoạt động.');
        }

        $overlapping = fn (): Builder => ClassSession::query()
            ->where('status', ClassSessionStatus::Scheduled)
            ->when($current, fn ($query) => $query->whereKeyNot($current->id))
            ->where('starts_at', '<', $data['ends_at'])
            ->where('ends_at', '>', $data['starts_at']);

        if ($overlapping()->where('trainer_id', $trainer->id)->lockForUpdate()->exists()) {
            $this->reject('trainer_id', 'Huấn luyện viên đã có buổi học khác trùng giờ.');
        }

        if (PtAppointment::query()->scheduled()->overlapping($data['starts_at'], $data['ends_at'])->where('trainer_id', $trainer->id)->lockForUpdate()->exists()) {
            $this->reject('trainer_id', 'Huấn luyện viên đã có lịch PT trùng giờ.');
        }

        if (filled($data['room'] ?? null) && $overlapping()->where('room', $data['room'])->lockForUpdate()->exists()) {
            $this->reject('room', 'Phòng đã có buổi học khác trùng giờ.');
        }
    }

    private function differs(mixed $current, mixed $new): bool
    {
        return $current instanceof CarbonInterface ? ! $current->equalTo($new) : $current != $new;
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
