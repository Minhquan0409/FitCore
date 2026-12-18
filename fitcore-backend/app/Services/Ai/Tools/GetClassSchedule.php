<?php

namespace App\Services\Ai\Tools;

use App\Enums\CatalogStatus;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Services\Ai\ChatTool;
use App\Services\MemberClassSchedule;
use App\Support\VietnameseDate;
use Illuminate\Support\Arr;

/** Buổi học sắp tới và việc hội viên có đặt được không; cùng quy tắc với trang Lớp học. */
class GetClassSchedule extends ChatTool
{
    private const LIMIT = 10;

    public function __construct(private MemberClassSchedule $schedule) {}

    public function name(): string
    {
        return 'get_class_schedule';
    }

    public function description(): string
    {
        return 'Các buổi học (lớp bộ môn như Yoga, Zumba…) sắp diễn ra, sớm nhất trước, tối đa 10 buổi: giờ học, huấn luyện viên, phòng, '
            .'số chỗ còn lại, hội viên đã đặt chưa và có đặt được không (kèm lý do nếu không).';
    }

    public function parameters(): array
    {
        return $this->schema([
            'from' => ['type' => 'string', 'description' => 'Chỉ lấy từ ngày này, dạng YYYY-MM-DD.'],
            'to' => ['type' => 'string', 'description' => 'Chỉ lấy đến hết ngày này, dạng YYYY-MM-DD.'],
            'gym_class' => ['type' => 'string', 'description' => 'Tên bộ môn hoặc một phần tên, ví dụ "yoga".'],
        ]);
    }

    public function run(Member $member, array $input): array
    {
        $from = $this->text($input, 'from', 10);
        $to = $this->text($input, 'to', 10);

        if (! $this->isDate($from) || ! $this->isDate($to) || ($from !== null && $to !== null && $to < $from)) {
            return ['error' => 'from và to phải có dạng YYYY-MM-DD (năm-tháng-ngày) và to không được trước from.'];
        }

        $classIds = null;
        $className = $this->text($input, 'gym_class', 60);

        if ($className !== null) {
            $like = '%'.addcslashes($className, '%_\\').'%';
            $classIds = GymClass::query()->where('status', CatalogStatus::Active)->where('name', 'like', $like)->pluck('id')->all();

            if ($classIds === []) {
                return ['sessions' => [], 'message' => "Không có bộ môn nào tên \"{$className}\"."];
            }
        }

        $sessions = $this->schedule->upcoming($from, $to, $classIds)->limit(self::LIMIT)->get();
        $this->schedule->annotate($member, $sessions);

        $result = ['sessions' => $sessions->map(fn (ClassSession $session) => [
            'id' => $session->id,
            'gym_class' => $session->gymClass->name,
            'trainer' => $session->trainer->user->name,
            'weekday' => VietnameseDate::weekday($session->starts_at),
            'date' => $session->starts_at->toDateString(),
            'start_time' => $session->starts_at->format('H:i'),
            'end_time' => $session->ends_at->format('H:i'),
            'room' => $session->room,
            'seats_left' => max(0, $session->capacity - (int) $session->booked_count),
            'booked_by_me' => $session->my_booking_id !== null,
            'can_book' => $session->can_book,
            'unavailable_reason' => $session->unavailable_reason,
        ])->all()];

        if ($sessions->isEmpty()) {
            $result['message'] = 'Không có buổi học nào sắp diễn ra trong khoảng thời gian này.';
        }

        return $result;
    }

    public function cards(array $result): array
    {
        return array_map(fn (array $session) => [
            'type' => 'class_session',
            ...Arr::only($session, ['id', 'weekday', 'date', 'start_time', 'end_time', 'room', 'trainer', 'seats_left', 'can_book', 'unavailable_reason']),
            'title' => $session['gym_class'],
        ], $result['sessions'] ?? []);
    }

    /** Ngày đúng dạng Y-m-d và có thật (không nhận 2026-02-30); null được coi là hợp lệ vì tham số không bắt buộc. */
    private function isDate(?string $value): bool
    {
        if ($value === null) {
            return true;
        }

        // createFromFormat tự "tràn" ngày (30/02 thành 02/03), nên phải so lại với chuỗi gốc.
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
