<?php

namespace Tests\Feature;

use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\PlanStatus;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\Exercise;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\NutritionPlan;
use App\Models\Subscription;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanItem;
use App\Services\Ai\ChatToolbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Công cụ chỉ đọc của trợ lý chat: đúng dữ liệu, đúng phạm vi hội viên, không lộ thông tin cá nhân. */
class ChatToolsTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    private ChatToolbox $tools;

    protected function setUp(): void
    {
        parent::setUp();

        // Thứ Năm 10/12/2026: 12/12 là Thứ Bảy.
        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));

        $this->member = Member::factory()->create();
        $this->tools = app(ChatToolbox::class);
    }

    private function callTool(string $tool, array $input = [], ?Member $member = null): array
    {
        return $this->tools->run($tool, $input, $member ?? $this->member);
    }

    private function workoutPlan(Member $member, PlanStatus $status, string $title): WorkoutPlan
    {
        return WorkoutPlan::factory()->create(['member_id' => $member->id, 'status' => $status, 'title' => $title]);
    }

    private function workoutItem(WorkoutPlan $plan, string $exercise, array $attributes = []): WorkoutPlanItem
    {
        return WorkoutPlanItem::factory()->create([
            'workout_plan_id' => $plan->id,
            'exercise_id' => Exercise::factory()->create(['name' => $exercise])->id,
            ...$attributes,
        ]);
    }

    private function classSession(GymClass $class, string $start, array $overrides = []): ClassSession
    {
        return ClassSession::factory()->create([
            'gym_class_id' => $class->id,
            'starts_at' => $start,
            'ends_at' => Carbon::parse($start)->addHour(),
            'capacity' => 10,
            ...$overrides,
        ]);
    }

    private function subscribeToClass(GymClass $class): Subscription
    {
        return Subscription::factory()->active()->create(['member_id' => $this->member->id, 'category' => 'class', 'gym_class_id' => $class->id]);
    }

    // ----- Khai báo công cụ -----

    public function test_the_toolbox_exposes_exactly_the_expected_read_only_tools(): void
    {
        $names = array_column($this->tools->declarations(), 'name');
        sort($names);

        $this->assertSame(
            ['get_class_schedule', 'get_exercise_guide', 'get_gym_info', 'get_nutrition_plan', 'get_overview', 'get_workout_plan'],
            $names,
        );
    }

    public function test_every_declaration_is_complete_and_empty_properties_encode_as_a_json_object(): void
    {
        foreach ($this->tools->declarations() as $declaration) {
            $this->assertNotSame('', $declaration['description'], "{$declaration['name']} thiếu mô tả.");

            // Gemini từ chối "properties": []; mảng rỗng của PHP phải được mã hóa thành {}.
            $decoded = json_decode(json_encode($declaration));
            $this->assertSame('object', $decoded->parameters->type);
            $this->assertIsObject($decoded->parameters->properties, "{$declaration['name']}: properties phải mã hóa thành object.");
        }
    }

    public function test_an_unknown_tool_returns_an_error_instead_of_throwing(): void
    {
        $this->assertArrayHasKey('error', $this->callTool('delete_everything'));
        $this->assertSame([], $this->tools->cards('delete_everything', []));
    }

    public function test_tools_ignore_a_member_id_supplied_by_the_model(): void
    {
        $other = Member::factory()->create();
        $this->workoutPlan($other, PlanStatus::Active, 'Của người khác');
        Subscription::factory()->active()->create(['member_id' => $other->id, 'plan_name' => 'Gói người khác']);

        $input = ['member_id' => $other->id, 'id' => $other->id, 'user_id' => $other->user_id];

        $this->assertNull($this->callTool('get_workout_plan', $input)['plan']);
        $this->assertSame([], $this->callTool('get_overview', $input)['subscriptions']);
    }

    // ----- get_overview -----

    public function test_overview_returns_own_data_and_no_personal_details(): void
    {
        $this->member->user->update(['name' => 'Nguyễn Kín Đáo', 'phone' => '0911222333']);
        Subscription::factory()->active()->create(['member_id' => $this->member->id, 'plan_name' => 'Gói Gym 3 tháng']);
        Subscription::factory()->active()->create(['member_id' => Member::factory()->create()->id, 'plan_name' => 'Gói của người khác']);

        $result = $this->callTool('get_overview');

        $this->assertCount(1, $result['subscriptions']);
        $this->assertSame('Gói Gym 3 tháng', $result['subscriptions'][0]['plan_name']);
        $this->assertSame('Gym', $result['subscriptions'][0]['category']);
        $this->assertSame(29, $result['subscriptions'][0]['days_left']);

        $json = json_encode($result, JSON_UNESCAPED_UNICODE);
        foreach (['Nguyễn Kín Đáo', $this->member->user->email, '0911222333', 'Gói của người khác'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $json);
        }
    }

    // ----- get_workout_plan -----

    public function test_workout_plan_returns_the_active_plan_grouped_by_day_and_never_drafts(): void
    {
        $plan = $this->workoutPlan($this->member, PlanStatus::Active, 'Tăng cơ 8 tuần');
        $this->workoutItem($plan, 'Squat', ['day_no' => 1, 'position' => 1, 'sets' => 4, 'reps' => 8, 'completed_at' => now()]);
        $this->workoutItem($plan, 'Plank', ['day_no' => 2, 'position' => 1, 'sets' => null, 'reps' => null, 'duration_seconds' => 60]);
        $this->workoutItem($this->workoutPlan($this->member, PlanStatus::Draft, 'Bản nháp'), 'Bài trong nháp');
        $this->workoutItem($this->workoutPlan(Member::factory()->create(), PlanStatus::Active, 'Của người khác'), 'Bài người khác');

        $result = $this->callTool('get_workout_plan');

        $this->assertSame('Tăng cơ 8 tuần', $result['plan']['title']);
        $this->assertSame(2, $result['plan']['total']);
        $this->assertSame(1, $result['plan']['completed']);
        $this->assertCount(2, $result['days']);
        $this->assertSame('Squat', $result['days'][0]['exercises'][0]['name']);
        $this->assertTrue($result['days'][0]['exercises'][0]['done']);
        $this->assertSame(60, $result['days'][1]['exercises'][0]['duration_seconds']);

        $json = json_encode($result, JSON_UNESCAPED_UNICODE);
        foreach (['Bản nháp', 'Bài trong nháp', 'Của người khác', 'Bài người khác'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $json);
        }
    }

    public function test_workout_plan_can_be_narrowed_to_one_day(): void
    {
        $plan = $this->workoutPlan($this->member, PlanStatus::Active, 'Tăng cơ');
        $this->workoutItem($plan, 'Squat', ['day_no' => 1]);
        $this->workoutItem($plan, 'Plank', ['day_no' => 2]);

        $day = $this->callTool('get_workout_plan', ['day_no' => '2']);
        $this->assertCount(1, $day['days']);
        $this->assertSame('Plank', $day['days'][0]['exercises'][0]['name']);

        $missing = $this->callTool('get_workout_plan', ['day_no' => 9]);
        $this->assertSame([], $missing['days']);
        $this->assertStringContainsString('ngày tập số 9', $missing['message']);
    }

    public function test_workout_plan_is_empty_without_an_active_plan(): void
    {
        $this->workoutPlan($this->member, PlanStatus::Archived, 'Đã lưu trữ');

        $result = $this->callTool('get_workout_plan');

        $this->assertNull($result['plan']);
        $this->assertNotEmpty($result['message']);
    }

    // ----- get_nutrition_plan -----

    public function test_nutrition_plan_returns_meals_in_time_order_with_totals_and_never_drafts(): void
    {
        $plan = NutritionPlan::factory()->create(['member_id' => $this->member->id, 'status' => PlanStatus::Active, 'title' => 'Giảm mỡ']);
        $plan->meals()->create(['name' => 'Bữa trưa', 'meal_time' => '12:00', 'foods' => 'Cơm gà', 'calories' => 700, 'protein_g' => 40, 'carb_g' => 80, 'fat_g' => 20]);
        $plan->meals()->create(['name' => 'Bữa sáng', 'meal_time' => '07:00', 'foods' => 'Yến mạch', 'calories' => 450, 'protein_g' => 30.5, 'carb_g' => 60, 'fat_g' => 10]);
        NutritionPlan::factory()->create(['member_id' => $this->member->id, 'status' => PlanStatus::Draft, 'title' => 'Thực đơn nháp']);

        $result = $this->callTool('get_nutrition_plan');

        $this->assertSame('Giảm mỡ', $result['plan']['title']);
        $this->assertSame(['Bữa sáng', 'Bữa trưa'], array_column($result['meals'], 'name'));
        $this->assertSame('07:00', $result['meals'][0]['time']);
        $this->assertSame(1150, $result['totals']['calories']);
        $this->assertSame(70.5, $result['totals']['protein_g']);
        $this->assertStringNotContainsString('Thực đơn nháp', json_encode($result, JSON_UNESCAPED_UNICODE));
    }

    public function test_nutrition_plan_is_empty_without_an_active_plan(): void
    {
        $this->assertNull($this->callTool('get_nutrition_plan')['plan']);
    }

    // ----- get_class_schedule -----

    public function test_class_schedule_lists_upcoming_sessions_with_booking_state(): void
    {
        $yoga = GymClass::factory()->create(['name' => 'Yoga']);
        $zumba = GymClass::factory()->create(['name' => 'Zumba']);
        $this->subscribeToClass($yoga);

        $bookable = $this->classSession($yoga, '2026-12-12 09:00:00');
        $uncovered = $this->classSession($zumba, '2026-12-13 09:00:00');
        $this->classSession($yoga, '2026-12-09 09:00:00');
        $this->classSession($yoga, '2026-12-14 09:00:00', ['status' => ClassSessionStatus::Cancelled]);
        $this->classSession(GymClass::factory()->create(['status' => CatalogStatus::Inactive]), '2026-12-15 09:00:00');

        $sessions = collect($this->callTool('get_class_schedule')['sessions'])->keyBy('id');

        $this->assertSame([$bookable->id, $uncovered->id], $sessions->keys()->all());
        $this->assertSame('Thứ Bảy', $sessions[$bookable->id]['weekday']);
        $this->assertSame('2026-12-12', $sessions[$bookable->id]['date']);
        $this->assertSame('09:00', $sessions[$bookable->id]['start_time']);
        $this->assertSame('10:00', $sessions[$bookable->id]['end_time']);
        $this->assertTrue($sessions[$bookable->id]['can_book']);
        $this->assertNull($sessions[$bookable->id]['unavailable_reason']);
        $this->assertFalse($sessions[$uncovered->id]['can_book']);
        $this->assertStringContainsString('Zumba', $sessions[$uncovered->id]['unavailable_reason']);
    }

    public function test_class_schedule_reports_my_booking_and_remaining_seats(): void
    {
        $yoga = GymClass::factory()->create(['name' => 'Yoga']);
        $this->subscribeToClass($yoga);
        $mine = $this->classSession($yoga, '2026-12-12 09:00:00');
        $shared = $this->classSession($yoga, '2026-12-13 09:00:00', ['capacity' => 3]);
        ClassBooking::factory()->create(['class_session_id' => $mine->id, 'member_id' => $this->member->id]);
        ClassBooking::factory()->create(['class_session_id' => $shared->id, 'member_id' => Member::factory()->create()->id]);

        $sessions = collect($this->callTool('get_class_schedule')['sessions'])->keyBy('id');

        $this->assertTrue($sessions[$mine->id]['booked_by_me']);
        $this->assertFalse($sessions[$mine->id]['can_book']);
        $this->assertSame(9, $sessions[$mine->id]['seats_left']);
        $this->assertFalse($sessions[$shared->id]['booked_by_me']);
        $this->assertSame(2, $sessions[$shared->id]['seats_left']);
    }

    public function test_class_schedule_filters_by_class_name_and_dates(): void
    {
        $yoga = GymClass::factory()->create(['name' => 'Yoga']);
        $zumba = GymClass::factory()->create(['name' => 'Zumba']);
        $this->classSession($yoga, '2026-12-12 09:00:00');
        $this->classSession($zumba, '2026-12-20 09:00:00');

        $byName = $this->callTool('get_class_schedule', ['gym_class' => 'yoga'])['sessions'];
        $this->assertSame(['Yoga'], array_column($byName, 'gym_class'));

        $byDate = $this->callTool('get_class_schedule', ['from' => '2026-12-20', 'to' => '2026-12-20'])['sessions'];
        $this->assertSame(['Zumba'], array_column($byDate, 'gym_class'));

        $none = $this->callTool('get_class_schedule', ['gym_class' => 'Pilates']);
        $this->assertSame([], $none['sessions']);
        $this->assertStringContainsString('Pilates', $none['message']);
    }

    public function test_class_schedule_rejects_bad_dates_with_a_message_the_model_can_fix(): void
    {
        foreach ([['from' => 'ngày mai'], ['to' => '2026-02-30'], ['from' => '2026-12-20', 'to' => '2026-12-12']] as $input) {
            $this->assertArrayHasKey('error', $this->callTool('get_class_schedule', $input), json_encode($input));
        }
    }

    public function test_class_schedule_returns_at_most_ten_sessions(): void
    {
        $yoga = GymClass::factory()->create();

        foreach (range(1, 12) as $day) {
            $this->classSession($yoga, Carbon::parse('2026-12-11 09:00:00')->addDays($day)->toDateTimeString());
        }

        $this->assertCount(10, $this->callTool('get_class_schedule')['sessions']);
    }

    public function test_class_schedule_cards_describe_each_session_for_the_interface(): void
    {
        $yoga = GymClass::factory()->create(['name' => 'Yoga']);
        $session = $this->classSession($yoga, '2026-12-12 09:00:00');

        $result = $this->callTool('get_class_schedule');
        $cards = $this->tools->cards('get_class_schedule', $result);

        $this->assertCount(1, $cards);
        $this->assertSame('class_session', $cards[0]['type']);
        $this->assertSame($session->id, $cards[0]['id']);
        $this->assertSame('Yoga', $cards[0]['title']);
        $this->assertArrayHasKey('can_book', $cards[0]);
    }

    // ----- get_exercise_guide -----

    public function test_exercise_guide_finds_active_exercises_exact_match_first_and_hides_inactive_ones(): void
    {
        Exercise::factory()->create(['name' => 'Squat nhảy', 'instructions' => 'Bật cao.']);
        Exercise::factory()->create(['name' => 'Squat', 'instructions' => 'Hạ hông xuống.', 'video_url' => 'https://www.youtube.com/watch?v=abcDEF_-123']);
        Exercise::factory()->create(['name' => 'Squat cũ', 'status' => CatalogStatus::Inactive]);
        Exercise::factory()->create(['name' => 'Bench Press']);

        $result = $this->callTool('get_exercise_guide', ['name' => 'squat']);

        $this->assertSame(['Squat', 'Squat nhảy'], array_column($result['exercises'], 'name'));
        $this->assertSame('Hạ hông xuống.', $result['exercises'][0]['instructions']);
        $this->assertSame('https://www.youtube.com/watch?v=abcDEF_-123', $result['exercises'][0]['video_url']);
        $this->assertNull($result['exercises'][1]['video_url']);

        $cards = $this->tools->cards('get_exercise_guide', $result);
        $this->assertCount(1, $cards);
        $this->assertSame('Squat', $cards[0]['title']);
        $this->assertSame('https://www.youtube.com/watch?v=abcDEF_-123', $cards[0]['video_url']);
    }

    public function test_exercise_guide_ignores_a_video_link_that_is_not_recognisable(): void
    {
        Exercise::factory()->create(['name' => 'Plank', 'video_url' => 'https://example.com/not-a-video']);

        $result = $this->callTool('get_exercise_guide', ['name' => 'plank']);

        $this->assertNull($result['exercises'][0]['video_url']);
        $this->assertSame([], $this->tools->cards('get_exercise_guide', $result));
    }

    public function test_exercise_guide_treats_wildcards_literally_and_limits_results(): void
    {
        foreach (range(1, 5) as $number) {
            Exercise::factory()->create(['name' => "Plank {$number}"]);
        }

        $this->assertSame([], $this->callTool('get_exercise_guide', ['name' => '%'])['exercises']);
        $this->assertSame([], $this->callTool('get_exercise_guide', ['name' => '_'])['exercises']);
        $this->assertCount(3, $this->callTool('get_exercise_guide', ['name' => 'plank'])['exercises']);
    }

    public function test_exercise_guide_also_finds_exercises_by_muscle_group_with_name_matches_first(): void
    {
        Exercise::factory()->create(['name' => 'Bench Press', 'muscle_group' => 'Ngực']);
        Exercise::factory()->create(['name' => 'Cable Fly', 'muscle_group' => 'Ngực']);
        Exercise::factory()->create(['name' => 'Ngực lớn tập nhanh', 'muscle_group' => 'Tay']);
        Exercise::factory()->create(['name' => 'Squat', 'muscle_group' => 'Chân']);
        Exercise::factory()->create(['name' => 'Dip', 'muscle_group' => 'Ngực', 'status' => CatalogStatus::Inactive]);

        $result = $this->callTool('get_exercise_guide', ['name' => 'ngực']);

        $this->assertSame(['Ngực lớn tập nhanh', 'Bench Press', 'Cable Fly'], array_column($result['exercises'], 'name'));
    }

    public function test_exercise_guide_requires_a_name(): void
    {
        $this->assertArrayHasKey('error', $this->callTool('get_exercise_guide'));
        $this->assertArrayHasKey('error', $this->callTool('get_exercise_guide', ['name' => '   ']));
        $this->assertArrayHasKey('error', $this->callTool('get_exercise_guide', ['name' => ['squat']]));
    }

    // ----- get_gym_info -----

    public function test_gym_info_uses_the_configured_details_and_only_active_catalogue_items(): void
    {
        config(['gym.name' => 'FITCORE TEST', 'gym.address' => '1 Phố Thử', 'gym.phone' => '0900000000', 'gym.opens_at' => '06:00', 'gym.closes_at' => '21:30']);
        MembershipPlan::factory()->create(['name' => 'Gói Gym 1 tháng', 'price' => 500000, 'duration_days' => 30, 'benefits' => 'Tập không giới hạn']);
        MembershipPlan::factory()->create(['name' => 'Gói đã ngừng bán', 'status' => CatalogStatus::Inactive]);
        GymClass::factory()->create(['name' => 'Yoga']);
        GymClass::factory()->create(['name' => 'Bộ môn đã ngừng', 'status' => CatalogStatus::Inactive]);

        $result = $this->callTool('get_gym_info');

        $this->assertSame('FITCORE TEST', $result['gym']['name']);
        $this->assertSame('06:00', $result['gym']['opens_at']);
        $this->assertSame('21:30', $result['gym']['closes_at']);
        $this->assertSame(['Gói Gym 1 tháng'], array_column($result['plans'], 'name'));
        $this->assertSame(500000, $result['plans'][0]['price_vnd']);
        $this->assertSame(['Yoga'], array_column($result['classes'], 'name'));
    }
}
