<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Chạy hai tiến trình PHP thật cùng lúc. Dùng DatabaseMigrations vì dữ liệu phải được commit
 * thì tiến trình khác mới thấy.
 */
class ConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /**
     * Giữ khóa tài khoản hội viên để mọi tiến trình cùng dừng ở đó, rồi thả một lượt.
     *
     * @param  list<int>  $lockedUserIds
     * @param  list<array{string, int}>  $jobs  [nghiệp vụ, id đối tượng]
     * @return list<string> kết quả đã sắp xếp
     */
    private function race(array $lockedUserIds, array $jobs): array
    {
        $connection = config('database.connections.'.config('database.default'));
        $env = [
            'APP_ENV' => 'testing',
            // Tiến trình phụ dùng đồng hồ thật, nên mở cửa cả ngày để test chạy được vào mọi giờ.
            'GYM_OPENS_AT' => '00:00',
            'GYM_CLOSES_AT' => '24:00',
            'DB_CONNECTION' => config('database.default'),
            'DB_HOST' => $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'],
            'DB_USERNAME' => $connection['username'],
            'DB_PASSWORD' => (string) $connection['password'],
        ];

        DB::beginTransaction();

        try {
            User::query()->whereKey($lockedUserIds)->lockForUpdate()->get();

            $processes = array_map(function (array $job) use ($env) {
                $process = new Process(
                    [PHP_BINARY, base_path('tests/Support/concurrent_worker.php'), $job[0], (string) $this->admin->id, (string) $job[1]],
                    base_path(), $env, null, 30,
                );
                $process->start();

                return $process;
            }, $jobs);

            foreach ($processes as $process) {
                $process->waitUntil(fn (string $type, string $output) => str_contains($output, 'ready'));
            }

            // Đủ thời gian để cả hai chạm vào khóa; chưa tiến trình nào được phép xong.
            usleep(700_000);

            foreach ($processes as $process) {
                $this->assertTrue($process->isRunning(), 'Tiến trình không chờ khóa: '.$process->getOutput().$process->getErrorOutput());
            }
        } finally {
            DB::commit();
        }

        $results = array_map(function (Process $process) {
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());

            return trim(str_replace('ready', '', $process->getOutput()));
        }, $processes);

        sort($results);

        return $results;
    }

    public function test_two_simultaneous_confirmations_activate_once(): void
    {
        $payment = Payment::factory()->create();

        $results = $this->race([$payment->member->user_id], [['confirm', $payment->id], ['confirm', $payment->id]]);

        $this->assertSame(['ok', 'rejected'], $results);
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $payment->subscription->status);
        $this->assertDatabaseCount('activity_logs', 1);
    }

    public function test_the_same_bank_reference_cannot_be_confirmed_twice_at_once(): void
    {
        [$first, $second] = Payment::factory()->count(2)->create(['method' => PaymentMethod::BankTransfer, 'reference' => 'FT-RACE']);

        $results = $this->race(
            [$first->member->user_id, $second->member->user_id],
            [['confirm', $first->id], ['confirm', $second->id]],
        );

        $this->assertSame(['ok', 'rejected'], $results);
        $this->assertSame(1, Payment::query()->where('status', PaymentStatus::Paid)->count());
        $this->assertSame(1, Subscription::query()->where('status', SubscriptionStatus::Active)->count());
    }

    public function test_two_simultaneous_check_ins_record_one_visit(): void
    {
        $member = Subscription::factory()->active()->create()->member;

        $results = $this->race([$member->user_id], [['check-in', $member->id], ['check-in', $member->id]]);

        $this->assertSame(['ok', 'rejected'], $results);
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_two_simultaneous_check_outs_succeed_once(): void
    {
        $visit = Attendance::factory()->create();

        $results = $this->race([$visit->member->user_id], [['check-out', $visit->id], ['check-out', $visit->id]]);

        $this->assertSame(['ok', 'rejected'], $results);
        $this->assertNotNull($visit->refresh()->checked_out_at);
    }

    public function test_two_simultaneous_records_take_the_last_pt_session_once(): void
    {
        $subscription = Subscription::factory()->active()->create(['category' => 'pt', 'pt_sessions' => 1]);
        $member = $subscription->member;

        $results = $this->race([$member->user_id], [['pt-session', $member->id], ['pt-session', $member->id]]);

        $this->assertSame(['ok', 'rejected'], $results);
        $this->assertDatabaseCount('pt_session_records', 1);
    }

    public function test_two_simultaneous_registrations_create_one_pending_subscription(): void
    {
        $member = Member::factory()->create();
        MembershipPlan::factory()->create();

        $results = $this->race([$member->user_id], [['register', $member->id], ['register', $member->id]]);

        $this->assertSame(['ok', 'rejected'], $results);
        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_two_members_racing_for_the_last_seat_book_once(): void
    {
        $class = GymClass::factory()->create();
        ClassSession::factory()->create(['gym_class_id' => $class->id, 'capacity' => 1, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour()]);
        [$first, $second] = Member::factory()->count(2)->create();

        foreach ([$first, $second] as $member) {
            Subscription::factory()->active()->create(['member_id' => $member->id, 'gym_class_id' => $class->id, 'category' => 'class']);
        }

        $results = $this->race([$first->user_id, $second->user_id], [['book-class', $first->id], ['book-class', $second->id]]);

        $this->assertSame(['ok', 'rejected'], $results);
        $this->assertSame(1, ClassSession::firstOrFail()->bookings()->where('status', 'booked')->count());
    }
}
