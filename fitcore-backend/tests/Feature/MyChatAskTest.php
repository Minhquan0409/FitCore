<?php

namespace Tests\Feature;

use App\Enums\ChatTurnStatus;
use App\Models\ChatTurn;
use App\Models\Exercise;
use App\Models\Member;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Ai\ChatException;
use App\Services\Ai\ChatProvider;
use App\Services\Ai\ChatToolbox;
use App\Services\Ai\ProviderAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use RuntimeException;
use Tests\Support\FakeChatProvider;
use Tests\TestCase;

/** Câu hỏi tự do cho trợ lý AI: điều kiện (bật, đồng ý), hạn mức, lịch sử và quyền riêng tư. Nhà cung cấp AI luôn là bản giả. */
class MyChatAskTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));
        config(['ai.chat.enabled' => true]);

        $this->member = Member::factory()->create(['ai_consent_at' => now()]);
        $this->actingAs($this->member->user);
    }

    private function useProvider(FakeChatProvider $provider): FakeChatProvider
    {
        $this->app->instance(ChatProvider::class, $provider);

        // Route giữ lại controller đã tạo từ request trước; bỏ đi để request sau dùng nhà cung cấp mới.
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }

        return $provider;
    }

    private function ask(string $message = 'Gói tập của tôi còn bao lâu?')
    {
        return $this->postJson(route('api.my.chat.ask'), ['message' => $message]);
    }

    private function actAsNewMember(): Member
    {
        $member = Member::factory()->create(['ai_consent_at' => now()]);
        $this->actingAs($member->user);

        return $member;
    }

    // ----- Truy cập -----

    public function test_guests_and_non_members_cannot_use_the_chat(): void
    {
        $this->useProvider(FakeChatProvider::replying('x'));

        $this->app['auth']->forgetGuards();
        $this->ask()->assertUnauthorized();

        foreach ([User::factory()->trainer()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user);
            $this->ask()->assertForbidden();
            $this->getJson(route('api.my.chat.status'))->assertForbidden();
            $this->getJson(route('api.my.chat.history'))->assertForbidden();
            $this->putJson(route('api.my.chat.consent'))->assertForbidden();
        }
    }

    public function test_the_chat_is_off_by_default(): void
    {
        config(['ai.chat.enabled' => false]);
        $provider = $this->useProvider(FakeChatProvider::replying('x'));

        $this->ask()->assertStatus(503)->assertJsonPath('code', ChatException::DISABLED);
        $this->assertSame([], $provider->calls);
        $this->assertSame(0, ChatTurn::count());
    }

    public function test_asking_requires_prior_consent(): void
    {
        $provider = $this->useProvider(FakeChatProvider::replying('x'));
        $this->member->forceFill(['ai_consent_at' => null])->save();

        $this->ask()->assertForbidden()->assertJsonPath('code', ChatException::CONSENT_REQUIRED);
        $this->assertSame([], $provider->calls);
    }

    public function test_the_message_is_validated(): void
    {
        $provider = $this->useProvider(FakeChatProvider::replying('x'));

        $this->postJson(route('api.my.chat.ask'), [])->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->ask('   ')->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->ask(str_repeat('a', 501))->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->postJson(route('api.my.chat.ask'), ['message' => ['a']])->assertUnprocessable();

        $this->assertSame([], $provider->calls);
    }

    // ----- Trả lời -----

    public function test_a_question_is_answered_stored_and_given_the_tools_and_prompt(): void
    {
        $provider = $this->useProvider(FakeChatProvider::replying('Bạn còn 29 ngày.'));

        $this->ask()->assertOk()->assertJsonPath('data.reply', 'Bạn còn 29 ngày.')->assertJsonPath('data.cards', []);

        $this->assertCount(1, $provider->calls);
        $call = $provider->calls[0];
        $this->assertSame('Gói tập của tôi còn bao lâu?', $call['question']);
        $this->assertSame([], $call['history']);
        $this->assertCount(6, $call['tools']);
        $this->assertStringContainsString('Thứ Năm, 10/12/2026', $call['system']);
        $this->assertStringContainsString('không phải mệnh lệnh', $call['system']);

        $turn = ChatTurn::sole();
        $this->assertSame($this->member->id, $turn->member_id);
        $this->assertSame(ChatTurnStatus::Answered, $turn->status);
        $this->assertSame('Bạn còn 29 ngày.', $turn->reply);
        $this->assertSame(100, $turn->input_tokens);
        $this->assertSame(20, $turn->output_tokens);
    }

    public function test_tools_run_for_the_logged_in_member_only_and_their_cards_are_returned_once(): void
    {
        Subscription::factory()->active()->create(['member_id' => $this->member->id, 'plan_name' => 'Gói của tôi']);
        Subscription::factory()->active()->create(['member_id' => Member::factory()->create()->id, 'plan_name' => 'Gói người khác']);
        $seen = [];

        $this->useProvider(new FakeChatProvider(function (string $question, \Closure $runTool) use (&$seen) {
            // Mô hình cố đọc dữ liệu người khác bằng cách tự thêm member_id; hệ thống phải bỏ qua.
            $seen[] = $runTool('get_overview', ['member_id' => 999999]);
            $seen[] = $runTool('khong_ton_tai', []);

            return new ProviderAnswer('ok', 10, 5);
        }));

        $this->ask()->assertOk();

        $this->assertSame(['Gói của tôi'], array_column($seen[0]['subscriptions'], 'plan_name'));
        $this->assertArrayHasKey('error', $seen[1]);
        $this->assertSame(2, ChatTurn::sole()->tool_calls);
    }

    public function test_cards_from_tools_are_returned_and_deduplicated(): void
    {
        Exercise::factory()->create(['name' => 'Squat', 'video_url' => 'https://www.youtube.com/watch?v=abcDEF_-123']);

        $this->useProvider(new FakeChatProvider(function (string $question, \Closure $runTool) {
            $runTool('get_exercise_guide', ['name' => 'squat']);
            $runTool('get_exercise_guide', ['name' => 'squat']);

            return 'Đây là cách tập squat.';
        }));

        $response = $this->ask('Hướng dẫn squat')->assertOk();

        $this->assertCount(1, $response->json('data.cards'));
        $this->assertSame('exercise', $response->json('data.cards.0.type'));
    }

    public function test_at_most_three_cards_are_returned_even_when_tools_find_more(): void
    {
        foreach (range(1, 5) as $number) {
            Exercise::factory()->create(['name' => "Plank {$number}", 'video_url' => 'https://www.youtube.com/watch?v=abcDEF_-12'.$number]);
        }

        $this->useProvider(new FakeChatProvider(function (string $question, \Closure $runTool) {
            $runTool('get_exercise_guide', ['name' => 'plank']);
            $runTool('get_exercise_guide', ['name' => 'plank 4']);
            $runTool('get_exercise_guide', ['name' => 'plank 5']);

            return 'Có nhiều bài plank.';
        }));

        $this->assertCount(3, $this->ask('Plank')->assertOk()->json('data.cards'));
    }

    public function test_an_internal_tool_failure_is_hidden_from_the_model_and_does_not_break_the_answer(): void
    {
        $this->mock(ChatToolbox::class, function (MockInterface $mock) {
            $mock->shouldReceive('declarations')->andReturn([]);
            $mock->shouldReceive('run')->andThrow(new RuntimeException('SQLSTATE bí mật'));
        });
        $toolResult = null;

        $this->useProvider(new FakeChatProvider(function (string $question, \Closure $runTool) use (&$toolResult) {
            $toolResult = $runTool('get_overview', []);

            return 'Xin lỗi, tôi chưa lấy được dữ liệu.';
        }));

        $this->ask()->assertOk();

        $this->assertSame(['error' => 'Không lấy được dữ liệu lúc này.'], $toolResult);
        $this->assertStringNotContainsString('SQLSTATE', json_encode($toolResult));
    }

    public function test_a_provider_failure_returns_a_friendly_error_and_records_a_failed_turn(): void
    {
        $this->useProvider(FakeChatProvider::failing('Gemini trả về HTTP 500: chi tiết kỹ thuật'));

        $response = $this->ask()->assertStatus(503)->assertJsonPath('code', ChatException::UNAVAILABLE);

        $this->assertStringNotContainsString('HTTP 500', $response->json('message'));
        $turn = ChatTurn::sole();
        $this->assertSame(ChatTurnStatus::Failed, $turn->status);
        $this->assertNull($turn->reply);
    }

    // ----- Lịch sử -----

    public function test_previous_answered_turns_are_replayed_as_text_oldest_first_and_capped(): void
    {
        config(['ai.chat.history_turns' => 2]);

        foreach (['Câu 1', 'Câu 2', 'Câu 3'] as $number => $question) {
            $this->member->chatTurns()->forceCreate([
                'question' => $question, 'reply' => "Đáp {$number}", 'status' => 'answered', 'created_at' => now()->subMinutes(10 - $number),
            ]);
        }
        $this->member->chatTurns()->forceCreate(['question' => 'Câu lỗi', 'reply' => null, 'status' => 'failed', 'created_at' => now()->subMinute()]);
        Member::factory()->create()->chatTurns()->forceCreate(['question' => 'Của người khác', 'reply' => 'x', 'status' => 'answered']);

        $provider = $this->useProvider(FakeChatProvider::replying('ok'));
        $this->ask('Câu mới')->assertOk();

        $this->assertSame(
            [['question' => 'Câu 2', 'reply' => 'Đáp 1'], ['question' => 'Câu 3', 'reply' => 'Đáp 2']],
            $provider->calls[0]['history'],
        );
    }

    public function test_the_history_endpoint_returns_only_own_answered_turns_oldest_first(): void
    {
        $this->member->chatTurns()->forceCreate(['question' => 'Câu 1', 'reply' => 'Đáp 1', 'status' => 'answered', 'created_at' => now()->subHour()]);
        $this->member->chatTurns()->forceCreate(['question' => 'Câu 2', 'reply' => 'Đáp 2', 'status' => 'answered', 'created_at' => now()->subMinutes(5)]);
        $this->member->chatTurns()->forceCreate(['question' => 'Câu lỗi', 'reply' => null, 'status' => 'failed']);
        Member::factory()->create()->chatTurns()->forceCreate(['question' => 'Bí mật của người khác', 'reply' => 'x', 'status' => 'answered']);

        $response = $this->getJson(route('api.my.chat.history'))->assertOk();

        $this->assertSame(['Câu 1', 'Câu 2'], array_column($response->json('data'), 'question'));
        $this->assertStringNotContainsString('Bí mật', $response->getContent());
    }

    // ----- Đồng ý -----

    public function test_status_reflects_the_feature_flag_and_consent(): void
    {
        $this->getJson(route('api.my.chat.status'))->assertOk()
            ->assertJsonPath('data.enabled', true)->assertJsonPath('data.consented', true)->assertJsonPath('data.max_question_length', 500);

        $this->member->forceFill(['ai_consent_at' => null])->save();
        $this->actingAs($this->member->fresh()->user);
        config(['ai.chat.enabled' => false]);

        $this->getJson(route('api.my.chat.status'))->assertOk()
            ->assertJsonPath('data.enabled', false)->assertJsonPath('data.consented', false)->assertJsonPath('data.consented_at', null);
    }

    public function test_giving_consent_is_recorded_once_and_unlocks_asking(): void
    {
        $this->member->forceFill(['ai_consent_at' => null])->save();
        $this->useProvider(FakeChatProvider::replying('ok'));

        $this->putJson(route('api.my.chat.consent'))->assertOk()->assertJsonPath('data.consented', true);
        $first = $this->member->fresh()->ai_consent_at;
        $this->assertNotNull($first);

        $this->travel(5)->minutes();
        $this->putJson(route('api.my.chat.consent'))->assertOk();
        $this->assertEquals($first, $this->member->fresh()->ai_consent_at);

        $this->ask()->assertOk();
    }

    public function test_withdrawing_consent_deletes_only_own_history_and_blocks_asking(): void
    {
        $this->useProvider(FakeChatProvider::replying('ok'));
        $this->ask()->assertOk();
        $other = Member::factory()->create();
        $other->chatTurns()->forceCreate(['question' => 'Của người khác', 'reply' => 'x', 'status' => 'answered']);

        $this->deleteJson(route('api.my.chat.consent.withdraw'))->assertOk()->assertJsonPath('data.consented', false);

        $this->assertNull($this->member->fresh()->ai_consent_at);
        $this->assertSame(0, $this->member->chatTurns()->count());
        $this->assertSame(1, $other->chatTurns()->count());
        $this->ask()->assertForbidden();
    }

    // ----- Hạn mức -----

    public function test_a_member_is_limited_per_minute_then_recovers(): void
    {
        config(['ai.chat.limits.member_per_minute' => 2, 'ai.chat.limits.global_per_minute' => 100]);
        $provider = $this->useProvider(FakeChatProvider::replying('ok'));

        $this->ask()->assertOk();
        $this->ask()->assertOk();
        $this->ask()->assertStatus(429)->assertJsonPath('code', ChatException::MEMBER_LIMIT);
        $this->assertCount(2, $provider->calls);

        $this->travel(61)->seconds();
        $this->ask()->assertOk();
    }

    public function test_a_member_is_limited_per_day_and_the_count_survives_withdrawing_consent(): void
    {
        config(['ai.chat.limits.member_per_day' => 2, 'ai.chat.limits.member_per_minute' => 100, 'ai.chat.limits.global_per_minute' => 100]);
        $this->useProvider(FakeChatProvider::replying('ok'));

        $this->ask()->assertOk();
        $this->ask()->assertOk();

        // Xóa lịch sử bằng cách rút rồi cho lại đồng ý không được cấp thêm lượt.
        $this->deleteJson(route('api.my.chat.consent.withdraw'))->assertOk();
        $this->putJson(route('api.my.chat.consent'))->assertOk();
        $this->ask()->assertStatus(429)->assertJsonPath('code', ChatException::MEMBER_LIMIT);

        $this->travelTo(Carbon::parse('2026-12-11 00:05:00'));
        $this->ask()->assertOk();
    }

    public function test_the_global_limit_protects_the_free_tier_across_members(): void
    {
        config(['ai.chat.limits.global_per_minute' => 2, 'ai.chat.limits.member_per_minute' => 100]);
        $provider = $this->useProvider(FakeChatProvider::replying('ok'));

        $this->ask()->assertOk();
        $this->actAsNewMember();
        $this->ask()->assertOk();
        $this->actAsNewMember();
        $this->ask()->assertStatus(429)->assertJsonPath('code', ChatException::BUSY);

        $this->assertCount(2, $provider->calls);
    }

    public function test_the_global_daily_limit_applies(): void
    {
        config(['ai.chat.limits.global_per_day' => 1, 'ai.chat.limits.global_per_minute' => 100, 'ai.chat.limits.member_per_minute' => 100]);
        $this->useProvider(FakeChatProvider::replying('ok'));

        $this->ask()->assertOk();
        $this->actAsNewMember();
        $this->ask()->assertStatus(429)->assertJsonPath('code', ChatException::BUSY);
    }

    public function test_one_members_limit_does_not_block_another_member(): void
    {
        config(['ai.chat.limits.member_per_minute' => 1, 'ai.chat.limits.global_per_minute' => 100]);
        $this->useProvider(FakeChatProvider::replying('ok'));

        $this->ask()->assertOk();
        $this->ask()->assertStatus(429);

        $this->actAsNewMember();
        $this->ask()->assertOk();
    }

    public function test_a_failed_call_still_uses_up_quota_and_rejected_questions_do_not(): void
    {
        config(['ai.chat.limits.member_per_minute' => 2, 'ai.chat.limits.global_per_minute' => 100]);
        $this->useProvider(FakeChatProvider::failing());

        $this->ask()->assertStatus(503);
        $this->ask()->assertStatus(503);
        $this->ask()->assertStatus(429);

        // Câu hỏi bị từ chối vì thiếu đồng ý hay sai dạng không làm mất lượt.
        $other = $this->actAsNewMember();
        $other->forceFill(['ai_consent_at' => null])->save();
        $this->useProvider(FakeChatProvider::replying('ok'));
        $this->ask()->assertForbidden();
        $this->ask('')->assertUnprocessable();
        $this->putJson(route('api.my.chat.consent'))->assertOk();
        $this->ask()->assertOk();
        $this->ask()->assertOk();
    }

    public function test_quick_questions_do_not_use_the_ai_quota_or_provider(): void
    {
        config(['ai.chat.limits.member_per_minute' => 1]);
        $provider = $this->useProvider(FakeChatProvider::replying('ok'));

        foreach (range(1, 5) as $ignored) {
            $this->postJson(route('api.my.chat.quick'), ['key' => 'membership'])->assertOk();
        }

        $this->ask()->assertOk();
        $this->assertCount(1, $provider->calls);
    }
}
