<?php

namespace Tests\Feature;

use App\Enums\PlanStatus;
use App\Models\ClassSession;
use App\Models\Exercise;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\NutritionPlan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanItem;
use App\Services\Ai\QuickAnswers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Các nút hỏi nhanh của trợ lý chat: trả lời thẳng từ database, không gọi dịch vụ AI. */
class MyChatQuickTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));
        $this->member = Member::factory()->create();
        $this->actingAs($this->member->user);
    }

    private function quick(string $key)
    {
        return $this->postJson(route('api.my.chat.quick'), ['key' => $key]);
    }

    public function test_guests_cannot_use_the_chat_endpoints(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson(route('api.my.chat.quick-actions'))->assertUnauthorized();
        $this->postJson(route('api.my.chat.quick'), ['key' => 'membership'])->assertUnauthorized();
    }

    public function test_only_members_can_use_the_chat_endpoints(): void
    {
        foreach ([User::factory()->trainer()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user);

            $this->getJson(route('api.my.chat.quick-actions'))->assertForbidden();
            $this->quick('membership')->assertForbidden();
        }
    }

    public function test_it_lists_the_quick_actions(): void
    {
        $response = $this->getJson(route('api.my.chat.quick-actions'))->assertOk();

        $this->assertSame(array_keys(QuickAnswers::ACTIONS), array_column($response->json('data'), 'key'));
        $this->assertSame('Gói tập của tôi còn bao lâu?', $response->json('data.0.label'));
    }

    public function test_every_action_replies_even_when_the_member_has_no_data(): void
    {
        foreach (array_keys(QuickAnswers::ACTIONS) as $key) {
            $response = $this->quick($key)->assertOk();

            $this->assertSame($key, $response->json('data.key'));
            $this->assertSame(QuickAnswers::ACTIONS[$key], $response->json('data.question'));
            $this->assertNotSame('', trim($response->json('data.reply')), $key);
            $this->assertIsArray($response->json('data.cards'));
        }
    }

    public function test_an_unknown_key_is_rejected(): void
    {
        $this->quick('delete_everything')->assertUnprocessable()->assertJsonValidationErrors('key');
        $this->postJson(route('api.my.chat.quick'), [])->assertUnprocessable()->assertJsonValidationErrors('key');
    }

    public function test_membership_answer_reports_the_remaining_days_of_own_subscriptions_only(): void
    {
        Subscription::factory()->active()->create(['member_id' => $this->member->id, 'plan_name' => 'Gói Gym 3 tháng']);
        Subscription::factory()->active()->create(['member_id' => Member::factory()->create()->id, 'plan_name' => 'Gói của người khác']);

        $reply = $this->quick('membership')->assertOk()->json('data.reply');

        $this->assertStringContainsString('Gói Gym 3 tháng', $reply);
        $this->assertStringContainsString('còn 29 ngày', $reply);
        $this->assertStringNotContainsString('Gói của người khác', $reply);
    }

    public function test_membership_answer_says_so_when_there_is_no_active_subscription(): void
    {
        $this->assertStringContainsString('chưa có gói tập', $this->quick('membership')->json('data.reply'));
    }

    public function test_workout_answer_lists_the_active_plan_and_ignores_other_members(): void
    {
        $plan = WorkoutPlan::factory()->create(['member_id' => $this->member->id, 'status' => PlanStatus::Active, 'title' => 'Tăng cơ 8 tuần']);
        WorkoutPlanItem::factory()->create([
            'workout_plan_id' => $plan->id,
            'exercise_id' => Exercise::factory()->create(['name' => 'Squat'])->id,
            'day_no' => 1,
            'sets' => 4,
            'reps' => 8,
        ]);
        WorkoutPlan::factory()->create(['member_id' => Member::factory()->create()->id, 'status' => PlanStatus::Active, 'title' => 'Kế hoạch người khác']);

        $reply = $this->quick('workout')->assertOk()->json('data.reply');

        $this->assertStringContainsString('Tăng cơ 8 tuần', $reply);
        $this->assertStringContainsString('Squat — 4 hiệp × 8 lần', $reply);
        $this->assertStringNotContainsString('Kế hoạch người khác', $reply);
    }

    public function test_nutrition_answer_lists_the_meals_of_the_active_plan(): void
    {
        $plan = NutritionPlan::factory()->create(['member_id' => $this->member->id, 'status' => PlanStatus::Active, 'title' => 'Giảm mỡ']);
        $plan->meals()->create(['name' => 'Bữa sáng', 'meal_time' => '07:00', 'foods' => 'Yến mạch', 'calories' => 450, 'protein_g' => 30, 'carb_g' => 60, 'fat_g' => 10]);

        $reply = $this->quick('nutrition')->assertOk()->json('data.reply');

        $this->assertStringContainsString('Giảm mỡ', $reply);
        $this->assertStringContainsString('07:00 Bữa sáng: Yến mạch (450 kcal)', $reply);
    }

    public function test_classes_answer_returns_upcoming_sessions_and_cards(): void
    {
        $yoga = GymClass::factory()->create(['name' => 'Yoga']);
        $session = ClassSession::factory()->create([
            'gym_class_id' => $yoga->id,
            'starts_at' => '2026-12-12 09:00:00',
            'ends_at' => '2026-12-12 10:00:00',
            'capacity' => 10,
        ]);

        $response = $this->quick('classes')->assertOk();

        $this->assertStringContainsString('Thứ Bảy 12/12 09:00–10:00 · Yoga', $response->json('data.reply'));
        $this->assertSame('class_session', $response->json('data.cards.0.type'));
        $this->assertSame($session->id, $response->json('data.cards.0.id'));
    }

    public function test_gym_info_answer_uses_the_configuration(): void
    {
        config(['gym.name' => 'FITCORE TEST', 'gym.opens_at' => '06:00', 'gym.closes_at' => '21:30']);

        $reply = $this->quick('gym_info')->assertOk()->json('data.reply');

        $this->assertStringContainsString('FITCORE TEST', $reply);
        $this->assertStringContainsString('06:00 – 21:30', $reply);
    }
}
