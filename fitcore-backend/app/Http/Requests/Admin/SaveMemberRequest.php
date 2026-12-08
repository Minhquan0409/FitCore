<?php

namespace App\Http\Requests\Admin;

use App\Enums\Gender;
use App\Http\Requests\AccountRules;
use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Dùng cho cả thêm và sửa hội viên. */
class SaveMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $member = $this->route('member');

        return $member
            ? $this->user()->can('update', $member)
            : $this->user()->can('create', Member::class);
    }

    public function rules(): array
    {
        return [
            ...AccountRules::account($this->route('member')?->user),
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before:today'],
            'address' => ['nullable', 'string', 'max:255'],
            'emergency_contact' => ['nullable', 'string', 'max:255'],
            'joined_at' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:today'],
        ];
    }

    public function attributes(): array
    {
        return AccountRules::attributes() + [
            'gender' => 'giới tính',
            'date_of_birth' => 'ngày sinh',
            'address' => 'địa chỉ',
            'emergency_contact' => 'liên hệ khẩn cấp',
            'joined_at' => 'ngày tham gia',
        ];
    }
}
