<?php

namespace App\Services\Ai;

use App\Models\Member;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Câu trả lời nhanh cho các nút gợi ý của trợ lý chat. Dữ liệu lấy thẳng từ database qua cùng bộ công cụ
 * với AI, không gọi dịch vụ bên ngoài nên luôn dùng được, kể cả khi AI hết hạn mức hay mất kết nối.
 */
class QuickAnswers
{
    /** Khóa → nội dung nút. */
    public const ACTIONS = [
        'membership' => 'Gói tập của tôi còn bao lâu?',
        'attendance' => 'Tháng này tôi đã tập mấy buổi?',
        'workout' => 'Kế hoạch tập luyện của tôi',
        'nutrition' => 'Thực đơn của tôi',
        'classes' => 'Lớp học sắp tới',
        'gym_info' => 'Giờ mở cửa và bảng giá',
    ];

    private const CLASS_LIMIT = 5;

    public function __construct(private ChatToolbox $tools) {}

    /** @return list<array{key: string, label: string}> */
    public function actions(): array
    {
        return array_map(
            fn (string $key, string $label) => ['key' => $key, 'label' => $label],
            array_keys(self::ACTIONS),
            self::ACTIONS,
        );
    }

    /**
     * @return array{key: string, question: string, reply: string, cards: list<array<string, mixed>>}
     *
     * @throws InvalidArgumentException khi $key không phải một câu hỏi nhanh
     */
    public function answer(string $key, Member $member): array
    {
        $content = match ($key) {
            'membership' => ['reply' => $this->membership($member)],
            'attendance' => ['reply' => $this->attendance($member)],
            'workout' => ['reply' => $this->workout($member)],
            'nutrition' => ['reply' => $this->nutrition($member)],
            'classes' => $this->classes($member),
            'gym_info' => ['reply' => $this->gymInfo($member)],
            default => throw new InvalidArgumentException("Không có câu hỏi nhanh \"{$key}\"."),
        };

        return ['key' => $key, 'question' => self::ACTIONS[$key], 'cards' => [], ...$content];
    }

    private function membership(Member $member): string
    {
        $overview = $this->tools->run('get_overview', [], $member);
        $lines = [];

        foreach ($overview['subscriptions'] as $subscription) {
            $line = "• {$subscription['plan_name']} ({$subscription['category']}): còn {$subscription['days_left']} ngày, hết hạn "
                .Carbon::parse($subscription['end_date'])->format('d/m/Y');

            if ($subscription['pt_remaining'] !== null) {
                $line .= ", còn {$subscription['pt_remaining']} buổi PT";
            }

            $lines[] = $line;
        }

        if ($lines === []) {
            $lines[] = 'Bạn chưa có gói tập nào đang hiệu lực.';
        }

        if ($overview['has_suspended']) {
            $lines[] = 'Bạn có gói tập đang tạm ngưng.';
        }

        if ($overview['has_pending_order']) {
            $lines[] = 'Bạn có đơn gói tập đang chờ thanh toán.';
        }

        return implode("\n", $lines);
    }

    private function attendance(Member $member): string
    {
        $attendance = $this->tools->run('get_overview', [], $member)['attendance'];
        $lastCheckIn = $attendance['last_check_in'];

        return implode("\n", [
            "Tháng này bạn đã tập {$attendance['this_month']} buổi.",
            $lastCheckIn === null
                ? 'Bạn chưa có lần check-in nào.'
                : 'Lần check-in gần nhất: '.Carbon::parse($lastCheckIn)->timezone(config('app.timezone'))->format('H:i d/m/Y').'.',
        ]);
    }

    private function workout(Member $member): string
    {
        $result = $this->tools->run('get_workout_plan', [], $member);

        if ($result['plan'] === null) {
            return $result['message'];
        }

        $plan = $result['plan'];
        $lines = ["Kế hoạch: {$plan['title']}"];

        if ($plan['goal']) {
            $lines[] = "Mục tiêu: {$plan['goal']}";
        }

        $lines[] = "Đã hoàn thành {$plan['completed']}/{$plan['total']} bài.";

        foreach ($result['days'] as $day) {
            $lines[] = '';
            $lines[] = "Ngày {$day['day_no']}:";

            foreach ($day['exercises'] as $exercise) {
                $load = $this->describeLoad($exercise);
                $lines[] = '• '.$exercise['name'].($load === '' ? '' : " — {$load}").($exercise['done'] ? ' (đã xong)' : '');
            }
        }

        return implode("\n", $lines);
    }

    private function nutrition(Member $member): string
    {
        $result = $this->tools->run('get_nutrition_plan', [], $member);

        if ($result['plan'] === null) {
            return $result['message'];
        }

        $plan = $result['plan'];
        $totals = $result['totals'];
        $lines = ["Thực đơn: {$plan['title']}"];

        if ($plan['goal']) {
            $lines[] = "Mục tiêu: {$plan['goal']}";
        }

        $lines[] = "Tổng một ngày: {$totals['calories']} kcal · đạm {$totals['protein_g']}g · tinh bột {$totals['carb_g']}g · chất béo {$totals['fat_g']}g";
        $lines[] = '';

        foreach ($result['meals'] as $meal) {
            $calories = $meal['calories'] === null ? '' : " ({$meal['calories']} kcal)";
            $lines[] = '• '.($meal['time'] ? "{$meal['time']} " : '')."{$meal['name']}: {$meal['foods']}{$calories}";
        }

        return implode("\n", $lines);
    }

    /** @return array{reply: string, cards?: list<array<string, mixed>>} */
    private function classes(Member $member): array
    {
        $sessions = array_slice($this->tools->run('get_class_schedule', [], $member)['sessions'], 0, self::CLASS_LIMIT);

        if ($sessions === []) {
            return ['reply' => 'Hiện chưa có buổi học nào sắp diễn ra.'];
        }

        $lines = ['Các buổi học sắp tới:'];

        foreach ($sessions as $session) {
            $line = "• {$session['weekday']} ".Carbon::parse($session['date'])->format('d/m')." {$session['start_time']}–{$session['end_time']} · {$session['gym_class']} · HLV {$session['trainer']}";
            $lines[] = $line.match (true) {
                $session['booked_by_me'] => ' · bạn đã đặt chỗ',
                $session['can_book'] => " · còn {$session['seats_left']} chỗ",
                default => " · không đặt được: {$session['unavailable_reason']}",
            };
        }

        $lines[] = 'Vào mục Lớp học để đặt chỗ.';

        return [
            'reply' => implode("\n", $lines),
            'cards' => $this->tools->cards('get_class_schedule', ['sessions' => $sessions]),
        ];
    }

    private function gymInfo(Member $member): string
    {
        $info = $this->tools->run('get_gym_info', [], $member);
        $gym = $info['gym'];
        $lines = [
            $gym['name'],
            "Địa chỉ: {$gym['address']}",
            "Điện thoại: {$gym['phone']}",
            "Giờ mở cửa: {$gym['opens_at']} – {$gym['closes_at']}",
        ];

        if ($info['plans'] !== []) {
            $lines[] = '';
            $lines[] = 'Bảng giá:';

            foreach ($info['plans'] as $plan) {
                $pt = $plan['pt_sessions'] === null ? '' : " · {$plan['pt_sessions']} buổi PT";
                $lines[] = "• {$plan['name']}: ".number_format($plan['price_vnd'], 0, ',', '.')."đ / {$plan['duration_days']} ngày{$pt}";
            }
        }

        if ($info['classes'] !== []) {
            $lines[] = '';
            $lines[] = 'Bộ môn: '.implode(', ', array_column($info['classes'], 'name')).'.';
        }

        return implode("\n", $lines);
    }

    /** "3 hiệp × 10 lần", "45 giây", "2 phút"; rỗng nếu bài tập không ghi khối lượng. */
    private function describeLoad(array $exercise): string
    {
        $parts = [];

        if ($exercise['sets'] !== null && $exercise['reps'] !== null) {
            $parts[] = "{$exercise['sets']} hiệp × {$exercise['reps']} lần";
        } elseif ($exercise['sets'] !== null) {
            $parts[] = "{$exercise['sets']} hiệp";
        } elseif ($exercise['reps'] !== null) {
            $parts[] = "{$exercise['reps']} lần";
        }

        if ($exercise['duration_seconds'] !== null) {
            $seconds = $exercise['duration_seconds'];
            $parts[] = $seconds >= 60 && $seconds % 60 === 0 ? intdiv($seconds, 60).' phút' : "{$seconds} giây";
        }

        return implode(', ', $parts);
    }
}
