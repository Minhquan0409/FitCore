<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\ProgressRecord;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tiến độ: chỉ thêm bản ghi mới, số đo hợp lệ, đúng phạm vi phân công. */
class ProgressTest extends TestCase
{
    use RefreshDatabase;

    private Trainer $trainer;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trainer = Trainer::factory()->create();
        $this->member = Member::factory()->create();
        TrainerAssignment::create([
            'trainer_id' => $this->trainer->id,
            'member_id' => $this->member->id,
            'assigned_by' => User::factory()->admin()->create()->id,
            'started_at' => now(),
        ]);
        $this->actingAs($this->trainer->user);
    }

    private function record(array $data = [], ?Member $member = null)
    {
        return $this->postJson(route('api.staff.members.progress.store', $member ?? $this->member), [
            'recorded_on' => today()->toDateString(),
            'weight_kg' => 72.5,
            ...$data,
        ]);
    }

    public function test_trainer_records_measurements_for_an_assigned_member(): void
    {
        $this->record(['body_fat_pct' => 18.5, 'waist_cm' => 80, 'training_result' => 'Squat 80kg x 5'])
            ->assertCreated()
            ->assertJsonPath('data.weight_kg', 72.5)
            ->assertJsonPath('data.body_fat_pct', 18.5)
            ->assertJsonPath('data.height_cm', null)
            ->assertJsonPath('data.recorded_by', $this->trainer->user->name);

        $this->assertDatabaseHas('progress_records', ['member_id' => $this->member->id, 'recorded_by' => $this->trainer->user_id]);
    }

    public function test_adding_a_new_measurement_keeps_the_older_ones(): void
    {
        $this->record(['weight_kg' => 80])->assertCreated();
        $this->record(['weight_kg' => 79])->assertCreated();

        $this->assertEqualsCanonicalizing(['79.00', '80.00'], ProgressRecord::pluck('weight_kg')->all());
    }

    public function test_trainer_edits_a_record_and_the_old_values_are_logged(): void
    {
        $id = $this->record(['weight_kg' => 80, 'note' => 'Cân sáng'])->assertCreated()->json('data.id');

        $this->putJson(route('api.staff.progress.update', $id), ['recorded_on' => today()->toDateString(), 'weight_kg' => 78.5])
            ->assertOk()->assertJsonPath('data.weight_kg', 78.5)->assertJsonPath('data.note', null);

        $log = ActivityLog::where('action', 'progress.updated')->sole();
        $this->assertSame($this->trainer->user_id, $log->user_id);
        $this->assertSame($this->member->id, $log->changes['member_id']);
        $this->assertEquals(80, $log->changes['before']['weight_kg']);
        $this->assertEquals(78.5, $log->changes['after']['weight_kg']);
        $this->assertSame('Cân sáng', $log->changes['before']['note']);
    }

    public function test_update_is_validated_like_a_new_record(): void
    {
        $id = $this->record()->json('data.id');

        $this->putJson(route('api.staff.progress.update', $id), ['recorded_on' => today()->toDateString(), 'weight_kg' => 5])->assertJsonValidationErrors('weight_kg');
        $this->putJson(route('api.staff.progress.update', $id), ['recorded_on' => today()->toDateString()])->assertJsonValidationErrors('weight_kg');
        $this->assertSame('72.50', ProgressRecord::findOrFail($id)->weight_kg);
    }

    public function test_trainer_deletes_a_record_and_the_deletion_is_logged(): void
    {
        $id = $this->record(['weight_kg' => 90])->json('data.id');

        $this->deleteJson(route('api.staff.progress.destroy', $id))->assertNoContent();

        $this->assertDatabaseMissing('progress_records', ['id' => $id]);
        $log = ActivityLog::where('action', 'progress.deleted')->sole();
        $this->assertEquals(90, $log->changes['before']['weight_kg']);
        $this->assertSame($id, $log->subject_id);
    }

    public function test_trainer_cannot_edit_or_delete_records_of_other_members(): void
    {
        $other = Trainer::factory()->create();
        $record = ProgressRecord::factory()->create(['member_id' => $this->member->id, 'recorded_by' => $this->trainer->user_id]);

        $this->actingAs($other->user);
        $this->putJson(route('api.staff.progress.update', $record), ['recorded_on' => today()->toDateString(), 'weight_kg' => 60])->assertForbidden();
        $this->deleteJson(route('api.staff.progress.destroy', $record))->assertForbidden();

        // Phân công kết thúc thì chính huấn luyện viên cũ cũng mất quyền.
        $this->member->currentAssignment()->update(['ended_at' => now()]);
        $this->actingAs($this->trainer->user)->deleteJson(route('api.staff.progress.destroy', $record))->assertForbidden();

        $this->assertDatabaseHas('progress_records', ['id' => $record->id]);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_admin_can_edit_and_delete_any_record_and_members_cannot(): void
    {
        $record = ProgressRecord::factory()->create(['recorded_by' => $this->trainer->user_id]);

        $this->actingAs($record->member->user)->deleteJson(route('api.staff.progress.destroy', $record))->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson(route('api.staff.progress.update', $record), ['recorded_on' => today()->toDateString(), 'weight_kg' => 70])->assertOk();
        $this->deleteJson(route('api.staff.progress.destroy', $record))->assertNoContent();
        $this->deleteJson(route('api.staff.progress.destroy', $record))->assertNotFound();
    }

    public function test_records_of_an_inactive_member_can_still_be_corrected(): void
    {
        $id = $this->record()->json('data.id');
        $this->member->user->forceFill(['status' => 'inactive'])->save();

        $this->putJson(route('api.staff.progress.update', $id), ['recorded_on' => today()->toDateString(), 'weight_kg' => 71])->assertOk();
    }

    public function test_measurements_are_validated(): void
    {
        $this->record(['weight_kg' => 5])->assertJsonValidationErrors('weight_kg');
        $this->record(['weight_kg' => 'abc'])->assertJsonValidationErrors('weight_kg');
        $this->record(['weight_kg' => 70.123])->assertJsonValidationErrors('weight_kg');
        $this->record(['body_fat_pct' => 90])->assertJsonValidationErrors('body_fat_pct');
        $this->record(['waist_cm' => -1])->assertJsonValidationErrors('waist_cm');
        $this->record(['recorded_on' => today()->addDay()->toDateString()])->assertJsonValidationErrors('recorded_on');
        $this->record(['recorded_on' => 'hôm qua'])->assertJsonValidationErrors('recorded_on');
        $this->record(['recorded_on' => null])->assertJsonValidationErrors('recorded_on');
        $this->record(['weight_kg' => null, 'note' => 'Chỉ có ghi chú'])->assertJsonValidationErrors('weight_kg');

        $this->assertDatabaseCount('progress_records', 0);
    }

    public function test_training_result_alone_is_enough(): void
    {
        $this->record(['weight_kg' => null, 'training_result' => 'Chạy 5km trong 30 phút'])->assertCreated();
    }

    public function test_trainer_cannot_read_or_write_other_members(): void
    {
        $stranger = Member::factory()->create();

        $this->record(member: $stranger)->assertForbidden();
        $this->getJson(route('api.staff.members.progress.index', $stranger))->assertForbidden();
        $this->assertDatabaseCount('progress_records', 0);
    }

    public function test_admin_can_record_for_any_member(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->record(member: Member::factory()->create())->assertCreated();
    }

    public function test_inactive_member_cannot_receive_records(): void
    {
        $this->member->user->forceFill(['status' => 'inactive'])->save();

        $this->record()->assertJsonValidationErrors(['member' => 'ngừng hoạt động']);
    }

    public function test_index_returns_history_chart_and_weight_summary(): void
    {
        ProgressRecord::factory()->create(['member_id' => $this->member->id, 'recorded_by' => $this->trainer->user_id, 'recorded_on' => today()->subDays(20), 'weight_kg' => 80]);
        ProgressRecord::factory()->create(['member_id' => $this->member->id, 'recorded_by' => $this->trainer->user_id, 'recorded_on' => today()->subDays(10), 'weight_kg' => null, 'height_cm' => 175]);
        ProgressRecord::factory()->create(['member_id' => $this->member->id, 'recorded_by' => $this->trainer->user_id, 'recorded_on' => today(), 'weight_kg' => 77.5]);
        ProgressRecord::factory()->create(['recorded_on' => today()]);

        $this->getJson(route('api.staff.members.progress.index', $this->member))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.weight_kg', 77.5)
            ->assertJsonPath('chart.0.weight_kg', 80)
            ->assertJsonPath('chart.2.weight_kg', 77.5)
            ->assertJsonPath('summary.count', 3)
            ->assertJsonPath('summary.weight_change_kg', -2.5)
            ->assertJsonPath('meta.total', 3);
    }

    public function test_summary_is_empty_without_weights(): void
    {
        $this->getJson(route('api.staff.members.progress.index', $this->member))
            ->assertOk()
            ->assertJsonPath('summary.count', 0)
            ->assertJsonPath('summary.weight_change_kg', null)
            ->assertJsonCount(0, 'chart');
    }
}
