<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\SubscriptionStatus;
use App\Events\AttendanceRecorded;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        // Giờ cố định để quy tắc "trong ngày" không phụ thuộc lúc chạy test.
        $this->travelTo(Carbon::parse('2026-12-10 15:00:00'));

        $this->admin = User::factory()->admin()->create();
        $this->member = Member::factory()->create();
        $this->actingAs($this->admin);
    }

    private function subscribe(array $attributes = [], ?Member $member = null): Subscription
    {
        return Subscription::factory()->active()->create(['member_id' => ($member ?? $this->member)->id, ...$attributes]);
    }

    private function visit(string $in, ?string $out = null, ?Member $member = null): Attendance
    {
        return Attendance::factory()->create([
            'member_id' => ($member ?? $this->member)->id,
            'checked_in_at' => $in,
            'checked_out_at' => $out,
            'recorded_by' => $this->admin->id,
        ]);
    }

    private function checkIn(?Member $member = null): TestResponse
    {
        return $this->postJson(route('api.admin.members.attendances.store', $member ?? $this->member));
    }

    private function checkOut(Attendance|int $attendance): TestResponse
    {
        return $this->postJson(route('api.admin.attendances.check-out', $attendance));
    }

    private function correct(Attendance $attendance, string $time, string $reason = 'Quên check-out'): TestResponse
    {
        return $this->patchJson(route('api.admin.attendances.correct', $attendance), ['checked_out_at' => $time, 'reason' => $reason]);
    }

    public function test_check_in_uses_the_server_time_and_announces_the_visit(): void
    {
        Event::fake([AttendanceRecorded::class]);
        $this->subscribe();

        $this->postJson(route('api.admin.members.attendances.store', $this->member), ['checked_in_at' => '2020-01-01T00:00'])
            ->assertCreated()
            ->assertJsonPath('data.checked_in_at', '2026-12-10T15:00:00+07:00')
            ->assertJsonPath('data.checked_out_at', null)
            ->assertJsonPath('data.state.value', 'inside')
            ->assertJsonPath('data.member.member_code', $this->member->member_code)
            ->assertJsonPath('data.recorded_by', $this->admin->name);

        Event::assertDispatched(AttendanceRecorded::class);
    }

    public function test_check_in_is_only_accepted_during_opening_hours(): void
    {
        $this->subscribe();

        foreach (['05:29:59', '22:00:00', '23:30:00'] as $time) {
            $this->travelTo(Carbon::parse("2026-12-10 {$time}"));
            $this->checkIn()->assertJsonValidationErrors(['member' => 'từ 05:30 đến 22:00']);
        }

        $this->assertDatabaseCount('attendances', 0);

        $this->travelTo(Carbon::parse('2026-12-10 05:30:00'));
        $this->checkOut($this->checkIn()->assertCreated()->json('data.id'))->assertOk();

        $this->travelTo(Carbon::parse('2026-12-10 21:59:59'));
        $this->checkIn()->assertCreated();
    }

    public function test_a_late_check_out_is_still_recorded_after_closing(): void
    {
        $visit = $this->visit('2026-12-10 21:00:00');
        $this->travelTo(Carbon::parse('2026-12-10 22:10:00'));

        $this->checkOut($visit)->assertOk()->assertJsonPath('data.checked_out_at', '2026-12-10T22:10:00+07:00');
    }

    public function test_check_in_is_refused_without_a_subscription_valid_today(): void
    {
        $this->checkIn()->assertJsonValidationErrors(['member' => 'không có gói tập còn hiệu lực']);

        $this->subscribe(['start_date' => '2026-11-01', 'end_date' => '2026-12-09']);
        $this->subscribe(['start_date' => '2026-12-11', 'end_date' => '2027-01-09']);
        $this->subscribe(['status' => SubscriptionStatus::Cancelled]);
        $this->checkIn()->assertJsonValidationErrors('member');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_the_first_and_last_day_of_a_subscription_are_valid(): void
    {
        $this->subscribe(['start_date' => '2026-12-10', 'end_date' => '2026-12-10']);

        $this->checkIn()->assertCreated();
    }

    public function test_check_in_explains_a_suspended_or_unpaid_subscription(): void
    {
        Subscription::factory()->create(['member_id' => $this->member->id]);
        $this->checkIn()->assertJsonValidationErrors(['member' => 'chờ thanh toán']);

        $this->subscribe(['status' => SubscriptionStatus::Suspended]);
        $this->checkIn()->assertJsonValidationErrors(['member' => 'tạm ngưng']);
    }

    public function test_check_in_is_refused_for_an_inactive_member(): void
    {
        $this->subscribe();
        $this->member->user->forceFill(['status' => AccountStatus::Inactive])->save();

        $this->checkIn()->assertJsonValidationErrors(['member' => 'ngừng hoạt động']);
    }

    public function test_a_second_check_in_needs_a_check_out_first(): void
    {
        $this->subscribe();
        $first = $this->checkIn()->json('data.id');

        $this->checkIn()->assertJsonValidationErrors(['member' => 'chưa check-out']);
        $this->assertDatabaseCount('attendances', 1);

        $this->checkOut($first)->assertOk();
        $this->checkIn()->assertCreated();
    }

    public function test_the_database_rejects_two_open_visits_on_one_day(): void
    {
        $this->visit('2026-12-10 08:00:00');

        $this->expectException(UniqueConstraintViolationException::class);

        $this->visit('2026-12-10 09:00:00');
    }

    public function test_a_forgotten_visit_does_not_block_the_next_day(): void
    {
        $this->subscribe();
        $this->visit('2026-12-09 18:00:00');

        $this->checkIn()->assertCreated();
    }

    public function test_check_out_records_the_time_and_duration_once(): void
    {
        $visit = $this->visit('2026-12-10 13:30:00');

        $this->checkOut($visit)
            ->assertOk()
            ->assertJsonPath('data.checked_out_at', '2026-12-10T15:00:00+07:00')
            ->assertJsonPath('data.duration_minutes', 90)
            ->assertJsonPath('data.state.value', 'completed');

        $this->travel(1)->hours();
        $this->checkOut($visit)->assertJsonValidationErrors(['attendance' => 'đã check-out']);
        $this->assertSame('15:00', $visit->refresh()->checked_out_at->format('H:i'));
    }

    public function test_check_out_needs_an_open_visit_from_today(): void
    {
        $this->checkOut(999)->assertNotFound();

        $forgotten = $this->visit('2026-12-09 18:00:00');
        $this->checkOut($forgotten)->assertJsonValidationErrors(['attendance' => 'ngày trước']);
        $this->assertNull($forgotten->refresh()->checked_out_at);
    }

    public function test_check_out_is_still_possible_after_the_subscription_is_cancelled(): void
    {
        $subscription = $this->subscribe();
        $visit = $this->checkIn()->json('data.id');
        $subscription->forceFill(['status' => SubscriptionStatus::Cancelled])->save();

        $this->checkOut($visit)->assertOk();
    }

    public function test_admin_closes_and_then_edits_a_forgotten_visit_with_a_trail(): void
    {
        $visit = $this->visit('2026-12-09 18:00:00');

        $this->correct($visit, '2026-12-09T20:00', 'Hội viên quên')
            ->assertOk()
            ->assertJsonPath('data.checked_in_at', '2026-12-09T18:00:00+07:00')
            ->assertJsonPath('data.checked_out_at', '2026-12-09T20:00:00+07:00')
            ->assertJsonPath('data.state.value', 'completed')
            ->assertJsonPath('data.correction.reason', 'Hội viên quên')
            ->assertJsonPath('data.correction.by', $this->admin->name);

        $this->correct($visit, '2026-12-09T19:30', 'Xem lại camera')->assertJsonPath('data.correction.reason', 'Xem lại camera');

        $logs = $visit->logs()->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertNull($logs[0]->changes['from']);
        $this->assertSame('2026-12-09T20:00:00+07:00', $logs[1]->changes['from']);
        $this->assertSame('2026-12-09T19:30:00+07:00', $logs[1]->changes['to']);
        $this->assertSame($this->admin->id, $logs[1]->user_id);
    }

    public function test_a_corrected_time_must_be_possible(): void
    {
        $visit = $this->visit('2026-12-08 18:00:00');

        $this->correct($visit, '2026-12-08T17:59')->assertJsonValidationErrors(['checked_out_at' => 'sau giờ vào']);
        $this->correct($visit, '2026-12-09T08:00')->assertJsonValidationErrors(['checked_out_at' => 'cùng ngày']);
        $this->correct($visit, '2026-12-08T22:01')->assertJsonValidationErrors(['checked_out_at' => 'đóng cửa']);

        $today = $this->visit('2026-12-10 14:00:00');
        $this->correct($today, '2026-12-10T15:01')->assertJsonValidationErrors(['checked_out_at' => 'tương lai']);

        $this->visit('2026-12-08 20:00:00', '2026-12-08 21:00:00');
        $this->correct($visit, '2026-12-08T20:30')->assertJsonValidationErrors(['checked_out_at' => 'chồng']);
        $this->correct($visit, '2026-12-08T20:00')->assertOk();

        $last = $this->visit('2026-12-07 21:00:00');
        $this->correct($last, '2026-12-07T22:00')->assertOk();

        $this->assertNull($today->refresh()->checked_out_at);
        $this->assertDatabaseCount('activity_logs', 2);
    }

    public function test_a_correction_needs_a_time_and_a_reason(): void
    {
        $visit = $this->visit('2026-12-09 18:00:00');

        $this->patchJson(route('api.admin.attendances.correct', $visit), [])
            ->assertJsonValidationErrors(['checked_out_at', 'reason']);
        $this->correct($visit, '2026-12-09T20:00:00Z')->assertJsonValidationErrors('checked_out_at');
    }

    public function test_history_is_filtered_and_summarised(): void
    {
        $other = Member::factory()->create();
        $old = $this->visit('2026-12-09 18:00:00');
        $done = $this->visit('2026-12-10 07:00:00', '2026-12-10 08:00:00');
        $open = $this->visit('2026-12-10 14:00:00', member: $other);

        $ids = fn (array $query) => $this->getJson(route('api.admin.attendances.index', $query))->assertOk()->json('data.*.id');

        $this->assertSame([$open->id, $done->id, $old->id], $ids([]));
        $this->assertSame([$open->id], $ids(['state' => 'inside']));
        $this->assertSame([$done->id], $ids(['state' => 'completed']));
        $this->assertSame([$old->id], $ids(['state' => 'forgotten']));
        $this->assertSame([$old->id], $ids(['date' => '2026-12-09']));
        $this->assertSame([$done->id, $old->id], $ids(['member' => $this->member->id]));
        $this->assertSame([$open->id], $ids(['search' => $other->member_code]));
        $this->assertSame([], $ids(['search' => '%']));

        $this->getJson(route('api.admin.attendances.index', ['state' => 'forgotten']))
            ->assertJsonPath('summary', ['today' => 2, 'inside' => 1, 'forgotten' => 1]);
        $this->getJson(route('api.admin.attendances.index', ['date' => '10/12/2026', 'state' => 'x']))
            ->assertJsonValidationErrors(['date', 'state']);
    }

    public function test_a_member_sees_only_their_own_history_without_internal_details(): void
    {
        $mine = $this->visit('2026-12-09 18:00:00');
        $this->visit('2026-12-10 09:00:00', member: Member::factory()->create());
        $this->correct($mine, '2026-12-09T20:00', 'Ghi chú nội bộ')->assertOk();

        $this->actingAs($this->member->user)
            ->getJson(route('api.my.attendances', ['member' => 999]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonMissingPath('data.0.member')
            ->assertJsonMissingPath('data.0.recorded_by')
            ->assertJsonMissingPath('data.0.correction');
    }

    public function test_only_an_admin_records_attendance(): void
    {
        $visit = $this->visit('2026-12-10 14:00:00');
        $this->subscribe();

        foreach ([$this->member->user, User::factory()->trainer()->create()] as $user) {
            $this->actingAs($user);
            $this->getJson(route('api.admin.attendances.index'))->assertForbidden();
            $this->checkIn()->assertForbidden();
            $this->checkOut($visit)->assertForbidden();
            $this->checkOut(999)->assertForbidden();
            $this->correct($visit, '2026-12-10T14:30')->assertForbidden();
        }

        $this->actingAs(User::factory()->trainer()->create())->getJson(route('api.my.attendances'))->assertForbidden();
        $this->assertNull($visit->refresh()->checked_out_at);
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_guests_are_rejected(): void
    {
        $this->app['auth']->guard()->logout();

        $this->getJson(route('api.admin.attendances.index'))->assertUnauthorized();
        $this->getJson(route('api.my.attendances'))->assertUnauthorized();
        $this->checkIn()->assertUnauthorized();
    }
}
