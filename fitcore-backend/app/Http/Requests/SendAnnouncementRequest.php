<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Admin gửi cho nhóm vai trò; huấn luyện viên gửi cho hội viên mình phụ trách (tất cả hoặc một số).
 * Phạm vi người nhận được Service kiểm tra lại, không tin ID từ trình duyệt.
 */
class SendAnnouncementRequest extends FormRequest
{
    public const ADMIN_AUDIENCES = ['members', 'trainers', 'everyone'];

    public const TRAINER_AUDIENCES = ['assigned', 'selected'];

    public function authorize(): bool
    {
        return $this->user()->hasRole(Role::Admin) || $this->user()->hasRole(Role::Trainer);
    }

    public function rules(): array
    {
        $isAdmin = $this->user()->hasRole(Role::Admin);

        return [
            'audience' => ['required', Rule::in($isAdmin ? self::ADMIN_AUDIENCES : self::TRAINER_AUDIENCES)],
            'member_ids' => [Rule::requiredIf($this->input('audience') === 'selected'), 'array', 'min:1', 'max:500'],
            'member_ids.*' => ['integer', 'distinct'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['audience' => 'đối tượng nhận', 'member_ids' => 'hội viên', 'title' => 'tiêu đề', 'body' => 'nội dung'];
    }
}
