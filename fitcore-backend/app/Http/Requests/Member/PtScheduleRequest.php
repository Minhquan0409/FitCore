<?php

namespace App\Http\Requests\Member;

use App\Services\PtAppointmentService;
use App\Services\PtScheduleService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Khung giờ hội viên đề nghị; dùng cho cả xem trước và gửi yêu cầu. */
class PtScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->member !== null;
    }

    public function rules(): array
    {
        return [
            'weekdays' => ['required', 'array', 'size:'.PtScheduleService::DAYS_PER_WEEK],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'start_time' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['required', 'integer', Rule::in(PtAppointmentService::DURATIONS)],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(PtScheduleService::MAX_DAYS_AHEAD)->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['weekdays.size' => 'Hãy chọn đúng '.PtScheduleService::DAYS_PER_WEEK.' ngày trong tuần.'];
    }

    public function attributes(): array
    {
        return [
            'weekdays' => 'ngày trong tuần',
            'start_time' => 'giờ tập',
            'duration_minutes' => 'thời lượng',
            'starts_on' => 'ngày bắt đầu',
            'note' => 'ghi chú',
        ];
    }
}
