<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Member;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MemberService
{
    private const ACCOUNT_FIELDS = ['name', 'email', 'phone', 'password'];

    private const PROFILE_FIELDS = ['gender', 'date_of_birth', 'address', 'emergency_contact', 'joined_at'];

    public function __construct(private AccountService $accounts, private ActivityLogger $activity) {}

    /** Tài khoản và hồ sơ được tạo cùng nhau: lỗi ở bước nào cũng không để lại dữ liệu dở dang. */
    public function create(array $data): Member
    {
        return DB::transaction(function () use ($data) {
            $user = $this->accounts->create(Arr::only($data, self::ACCOUNT_FIELDS), Role::Member);

            $member = $user->member()->create([
                ...Arr::only($data, self::PROFILE_FIELDS),
                'joined_at' => $data['joined_at'] ?? today(),
                'member_code' => 'TMP'.Str::random(16),
            ]);

            // Mã sinh từ khóa chính nên không trùng khi tạo đồng thời.
            $member->update(['member_code' => sprintf('HV%06d', $member->id)]);

            return $member;
        });
    }

    public function update(Member $member, array $data): Member
    {
        return DB::transaction(function () use ($member, $data) {
            $this->accounts->update($member->user, Arr::only($data, self::ACCOUNT_FIELDS));

            $profile = Arr::only($data, self::PROFILE_FIELDS);

            // Ngày tham gia không được xóa trống.
            if (empty($profile['joined_at'])) {
                unset($profile['joined_at']);
            }

            $member->fill($profile);
            $changes = $this->activity->diff($member, self::PROFILE_FIELDS);
            $member->save();

            if ($changes) {
                $this->activity->record('member.updated', $member, $changes);
            }

            return $member;
        });
    }
}
