<?php

namespace App\Http\Requests\Admin;

use App\Models\ClassSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/** Thêm và sửa buổi học; trạng thái chỉ đổi qua việc hủy buổi. */
class SaveClassSessionRequest extends FormRequest
{
    private const DATETIME = 'Y-m-d\TH:i';

    public function authorize(): bool
    {
        $session = $this->route('session');

        return $session
            ? $this->user()->can('update', $session)
            : $this->user()->can('create', ClassSession::class);
    }

    public function rules(): array
    {
        return [
            'gym_class_id' => ['required', 'integer', 'exists:gym_classes,id'],
            'trainer_id' => ['required', 'integer', 'exists:trainers,id'],
            'starts_at' => ['required', 'date_format:'.self::DATETIME],
            'ends_at' => ['required', 'date_format:'.self::DATETIME],
            'room' => ['nullable', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:200'],
        ];
    }

    /** Dữ liệu đã kiểm tra, giờ chuyển thành Carbon theo múi giờ ứng dụng để Service so sánh. */
    public function schedule(): array
    {
        $data = $this->validated();

        return [
            ...$data,
            'room' => filled($data['room'] ?? null) ? trim($data['room']) : null,
            'starts_at' => Carbon::createFromFormat(self::DATETIME, $data['starts_at'])->startOfMinute(),
            'ends_at' => Carbon::createFromFormat(self::DATETIME, $data['ends_at'])->startOfMinute(),
        ];
    }

    public function attributes(): array
    {
        return [
            'gym_class_id' => 'bộ môn',
            'trainer_id' => 'huấn luyện viên',
            'starts_at' => 'giờ bắt đầu',
            'ends_at' => 'giờ kết thúc',
            'room' => 'phòng',
            'capacity' => 'sức chứa',
        ];
    }
}
