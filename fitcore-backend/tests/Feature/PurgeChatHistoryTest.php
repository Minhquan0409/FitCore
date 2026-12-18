<?php

namespace Tests\Feature;

use App\Models\ChatTurn;
use App\Models\Member;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PurgeChatHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_deletes_turns_older_than_the_retention_period_only(): void
    {
        $this->travelTo(Carbon::parse('2026-12-18 03:00:00'));
        $member = Member::factory()->create();

        foreach ([['Cũ', now()->subDays(31)], ['Vừa đủ', now()->subDays(29)], ['Mới', now()->subHour()]] as [$question, $at]) {
            $member->chatTurns()->forceCreate(['question' => $question, 'reply' => 'x', 'status' => 'answered', 'created_at' => $at]);
        }

        $this->artisan('chat:purge-history')->expectsOutput('Đã xóa 1 lượt trò chuyện cũ.')->assertSuccessful();

        $this->assertSame(['Vừa đủ', 'Mới'], ChatTurn::orderBy('id')->pluck('question')->all());
    }

    public function test_it_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'chat:purge-history'));

        $this->assertCount(1, $events);
        $this->assertSame('0 3 * * *', $events->first()->expression);
    }
}
