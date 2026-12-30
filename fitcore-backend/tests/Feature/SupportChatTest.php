<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SupportChatTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    private User $admin;

    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = Member::factory()->create();
        $this->admin = User::factory()->admin()->create(['name' => 'Quản trị A']);
    }

    private function fromMember(string $body, ?Member $member = null): TestResponse
    {
        return $this->actingAs(($member ?? $this->member)->user)
            ->postJson('/api/my/messages', ['body' => $body, 'client_id' => 'c'.++$this->sent]);
    }

    private function fromAdmin(string $body, ?User $admin = null): TestResponse
    {
        return $this->actingAs($admin ?? $this->admin)
            ->postJson("/api/admin/members/{$this->member->id}/messages", ['body' => $body, 'client_id' => 'c'.++$this->sent]);
    }

    private function memberUnread(): int
    {
        return $this->actingAs($this->member->user)->getJson('/api/my/messages/unread-count')->json('unread_count');
    }

    private function staffUnread(): int
    {
        return $this->actingAs($this->admin)->getJson('/api/admin/conversations/unread-count')->json('unread_count');
    }

    public function test_member_and_admin_exchange_messages_in_one_conversation(): void
    {
        $this->fromMember('Phòng tập mở cửa lúc mấy giờ?')->assertCreated()->assertJsonPath('data.mine', true);
        $this->fromAdmin('Từ 5 giờ sáng bạn nhé.')->assertCreated()->assertJsonPath('data.from_member', false);

        $this->actingAs($this->member->user)->getJson('/api/my/messages')
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Phòng tập mở cửa lúc mấy giờ?')
            ->assertJsonPath('data.0.mine', true)
            ->assertJsonPath('data.1.mine', false)
            ->assertJsonPath('data.1.sender', 'Quản trị A')
            ->assertJsonPath('has_more', false);

        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_reading_the_thread_does_not_create_a_conversation(): void
    {
        $this->actingAs($this->member->user)->getJson('/api/my/messages')->assertOk()->assertJsonPath('data', []);
        $this->actingAs($this->admin)->getJson("/api/admin/members/{$this->member->id}/messages")
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('member.name', $this->member->user->name)
            ->assertJsonPath('member.active', true);

        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_a_member_only_sees_their_own_conversation(): void
    {
        $other = Member::factory()->create();
        $this->fromMember('Tin riêng của người khác', $other);

        $this->actingAs($this->member->user)->getJson('/api/my/messages')->assertOk()->assertJsonPath('data', []);
        $this->actingAs($this->member->user)->getJson("/api/admin/members/{$other->id}/messages")->assertForbidden();
        $this->assertSame(0, $this->memberUnread());
    }

    public function test_trainers_have_no_access_to_support_chat(): void
    {
        $trainer = Trainer::factory()->create()->user;

        $this->actingAs($trainer)->getJson('/api/admin/conversations')->assertForbidden();
        $this->actingAs($trainer)->getJson("/api/admin/members/{$this->member->id}/messages")->assertForbidden();
        $this->actingAs($trainer)->getJson('/api/my/messages')->assertForbidden();
    }

    public function test_resending_the_same_client_id_keeps_a_single_message(): void
    {
        $payload = ['body' => 'Xin chào', 'client_id' => 'lan-1'];

        $first = $this->actingAs($this->member->user)->postJson('/api/my/messages', $payload)->assertCreated();
        $again = $this->actingAs($this->member->user)->postJson('/api/my/messages', $payload)->assertCreated();

        $this->assertSame($first->json('data.id'), $again->json('data.id'));
        $this->assertDatabaseCount('conversation_messages', 1);
    }

    public function test_message_body_is_validated(): void
    {
        $this->fromMember('   ')->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->fromMember(str_repeat('a', 2001))->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->fromMember(str_repeat('a', 2000))->assertCreated();
    }

    public function test_unread_counts_follow_the_read_marks_of_each_side(): void
    {
        $this->fromMember('Một');
        $second = $this->fromMember('Hai')->json('data.id');

        $this->assertSame(2, $this->staffUnread());
        $this->assertSame(0, $this->memberUnread());

        $reply = $this->fromAdmin('Đã nhận')->json('data.id');

        // Trả lời chưa tự đánh dấu đã đọc: chỉ tính đến tin mà giao diện thật sự đã hiện.
        $this->assertSame(2, $this->staffUnread());
        $this->assertSame(1, $this->memberUnread());

        $this->actingAs($this->admin)->postJson("/api/admin/members/{$this->member->id}/messages/read", ['up_to' => $second])->assertNoContent();
        $this->actingAs($this->member->user)->postJson('/api/my/messages/read', ['up_to' => $reply])->assertNoContent();

        $this->assertSame(0, $this->staffUnread());
        $this->assertSame(0, $this->memberUnread());
    }

    public function test_read_mark_never_moves_back_or_past_the_latest_message(): void
    {
        $first = $this->fromMember('Một')->json('data.id');
        $second = $this->fromMember('Hai')->json('data.id');
        $url = "/api/admin/members/{$this->member->id}/messages/read";

        $this->actingAs($this->admin)->postJson($url, ['up_to' => $second + 100]);
        $this->actingAs($this->admin)->postJson($url, ['up_to' => $first]);

        $this->assertSame($second, Conversation::sole()->staff_read_id);

        $this->fromMember('Ba');
        $this->assertSame(1, $this->staffUnread());
    }

    public function test_messages_are_paged_by_id(): void
    {
        $this->fromMember('Tin 1');
        $conversation = Conversation::sole();

        foreach (range(2, 35) as $number) {
            ConversationMessage::create([
                'conversation_id' => $conversation->id, 'sender_id' => $this->member->user_id,
                'from_member' => true, 'client_id' => "x{$number}", 'body' => "Tin {$number}",
            ]);
        }

        $latest = $this->actingAs($this->member->user)->getJson('/api/my/messages')
            ->assertJsonCount(30, 'data')
            ->assertJsonPath('data.0.body', 'Tin 6')
            ->assertJsonPath('data.29.body', 'Tin 35')
            ->assertJsonPath('has_more', true);

        $this->getJson('/api/my/messages?before='.$latest->json('data.0.id'))
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.body', 'Tin 1')
            ->assertJsonPath('has_more', false);

        $this->getJson('/api/my/messages?after='.$latest->json('data.27.id'))
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'Tin 34');
    }

    public function test_admin_inbox_lists_latest_conversation_first_with_unread_count_and_search(): void
    {
        // Tên và email cố định: dữ liệu ngẫu nhiên có thể tình cờ khớp từ khóa tìm kiếm.
        $this->member->user->update(['name' => 'Lê Văn An', 'email' => 'an@fitcore.test']);
        $other = Member::factory()->create();
        $other->user->update(['name' => 'Trần Thị Bình']);

        $this->fromMember('Tin cũ hơn', $other);
        $this->travel(1)->minutes();
        $this->fromMember('Tin mới');
        $this->fromMember('Tin mới nhất');

        $this->actingAs($this->admin)->getJson('/api/admin/conversations')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.member.id', $this->member->id)
            ->assertJsonPath('data.0.unread_count', 2)
            ->assertJsonPath('data.0.last_message.body', 'Tin mới nhất')
            ->assertJsonPath('data.1.unread_count', 1);

        $this->getJson('/api/admin/conversations?search=Bình')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.member.id', $other->id);
    }

    public function test_every_admin_shares_the_same_inbox(): void
    {
        $second = User::factory()->admin()->create(['name' => 'Quản trị B']);
        $last = $this->fromMember('Cần hỗ trợ')->json('data.id');

        $this->actingAs($second)->postJson("/api/admin/members/{$this->member->id}/messages/read", ['up_to' => $last]);
        $this->fromAdmin('Mình hỗ trợ bạn', $second)->assertCreated();

        $this->assertSame(0, $this->staffUnread());
        $this->actingAs($this->admin)->getJson("/api/admin/members/{$this->member->id}/messages")
            ->assertJsonPath('data.1.sender', 'Quản trị B')
            ->assertJsonPath('data.1.mine', false);
    }

    public function test_admin_cannot_message_a_deactivated_member_but_keeps_the_history(): void
    {
        $this->fromMember('Trước khi khóa');
        $this->member->user->forceFill(['status' => 'inactive'])->save();

        $this->fromAdmin('Sau khi khóa')->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->actingAs($this->admin)->getJson("/api/admin/members/{$this->member->id}/messages")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('member.active', false);
    }

    public function test_sending_is_rate_limited(): void
    {
        foreach (range(1, 30) as $number) {
            $this->fromMember("Tin {$number}")->assertCreated();
        }

        $this->fromMember('Quá nhanh')->assertTooManyRequests();
    }
}
