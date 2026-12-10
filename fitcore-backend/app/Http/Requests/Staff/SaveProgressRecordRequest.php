<?php

namespace App\Http\Requests\Staff;

use App\Models\ProgressRecord;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** Thêm (theo hội viên) hoặc sửa (theo bản ghi) một lần đo; cần ít nhất một số đo hoặc kết quả tập luyện. */
class SaveProgressRecordRequest extends FormRequest
{
    /** Trường số đo và khoảng hợp lý (khớp độ chính xác của cột DECIMAL). */
    private const MEASURES = [
        'weight_kg' => [20, 400, 2],
        'height_cm' => [50, 260, 1],
        'body_fat_pct' => [1, 70, 1],
        'muscle_mass_kg' => [5, 200, 2],
        'chest_cm' => [30, 250, 1],
        'waist_cm' => [30, 250, 1],
        'hip_cm' => [30, 250, 1],
    ];

    public function authorize(): bool
    {
        $record = $this->route('progressRecord');

        if ($record instanceof ProgressRecord) {
            return $this->user()->can('update', $record);
        }

        // Nhân viên gửi theo hội viên trên đường dẫn; hội viên chỉ ghi cho chính mình.
        $member = $this->route('member') ?? $this->user()->member;

        return $member !== null && $this->user()->can('create', [ProgressRecord::class, $member]);
    }

    /** Trường tùy chọn không gửi được coi là bỏ trống, để sửa bản ghi thay thế hẳn giá trị cũ. */
    protected function prepareForValidation(): void
    {
        $optional = [...array_keys(self::MEASURES), 'training_result', 'note'];

        $this->merge(array_merge(array_fill_keys($optional, null), $this->all()));
    }

    public function rules(): array
    {
        $rules = [
            'recorded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:2000-01-01'],
            'training_result' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:255'],
        ];

        foreach (self::MEASURES as $field => [$min, $max, $decimals]) {
            $rules[$field] = ['nullable', 'numeric', "decimal:0,$decimals", "between:$min,$max"];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $fields = [...array_keys(self::MEASURES), 'training_result'];

            if (collect($fields)->every(fn (string $field) => blank($this->input($field))) && ! $validator->errors()->any()) {
                $validator->errors()->add('weight_kg', 'Nhập ít nhất một số đo hoặc kết quả tập luyện.');
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'recorded_on' => 'ngày đo',
            'weight_kg' => 'cân nặng',
            'height_cm' => 'chiều cao',
            'body_fat_pct' => 'tỷ lệ mỡ',
            'muscle_mass_kg' => 'khối lượng cơ',
            'chest_cm' => 'vòng ngực',
            'waist_cm' => 'vòng eo',
            'hip_cm' => 'vòng mông',
            'training_result' => 'kết quả tập luyện',
            'note' => 'ghi chú',
        ];
    }
}
