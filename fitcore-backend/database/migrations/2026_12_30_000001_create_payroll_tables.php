<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lương huấn luyện viên. Chỉ thêm bảng, cột và điền đơn giá cho dữ liệu đã có. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            // "2026-12": mỗi tháng một bảng lương.
            $table->char('month', 7)->unique();
            $table->unsignedTinyInteger('standard_days');
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE payrolls ADD CONSTRAINT chk_payrolls_days CHECK (standard_days BETWEEN 1 AND 31)');

        // Bảng nháp chỉ lưu ba số Admin nhập; các khoản tiền được ghi khi duyệt.
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained()->restrictOnDelete();
            $table->foreignId('trainer_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('work_days')->nullable();
            $table->unsignedTinyInteger('late_days')->default(0);
            $table->unsignedTinyInteger('absent_days')->default(0);
            foreach (['base_salary', 'salary_by_days', 'allowance', 'pt_amount', 'teaching_amount', 'on_time_amount', 'attendance_bonus', 'deduction_amount', 'total'] as $column) {
                $table->decimal($column, 12, 2)->nullable();
            }
            foreach (['pt_count', 'class_count', 'on_time_count'] as $column) {
                $table->unsignedSmallInteger($column)->nullable();
            }
            $table->timestamps();

            $table->unique(['payroll_id', 'trainer_id']);
        });

        Schema::table('gym_classes', function (Blueprint $table) {
            $table->decimal('teaching_fee', 12, 2)->nullable()->after('description');
            $table->decimal('on_time_bonus', 12, 2)->nullable()->after('teaching_fee');
        });

        // Bản chụp đơn giá khi tạo buổi: đổi giá bộ môn không làm đổi buổi đã xếp.
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->decimal('teaching_fee', 12, 2)->nullable()->after('status');
            $table->decimal('on_time_bonus', 12, 2)->nullable()->after('teaching_fee');
            $table->boolean('trainer_late')->default(false)->after('on_time_bonus');
            $table->string('pay_excluded_reason')->nullable()->after('trainer_late');
            $table->foreignId('payroll_id')->nullable()->after('pay_excluded_reason')->constrained()->restrictOnDelete();
        });

        // payroll_id: kỳ đã trả buổi này; deducted_payroll_id: kỳ đã trừ lại vì buổi bị hoàn sau khi trả.
        Schema::table('pt_session_records', function (Blueprint $table) {
            $table->decimal('commission_amount', 12, 2)->nullable()->after('note');
            $table->foreignId('payroll_id')->nullable()->after('commission_amount')->constrained()->restrictOnDelete();
            $table->foreignId('deducted_payroll_id')->nullable()->after('payroll_id')->constrained('payrolls')->restrictOnDelete();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('pt_session_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deducted_payroll_id');
            $table->dropConstrainedForeignId('payroll_id');
            $table->dropColumn('commission_amount');
        });
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payroll_id');
            $table->dropColumn(['teaching_fee', 'on_time_bonus', 'trainer_late', 'pay_excluded_reason']);
        });
        Schema::table('gym_classes', fn (Blueprint $table) => $table->dropColumn(['teaching_fee', 'on_time_bonus']));
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payrolls');
    }

    private function backfill(): void
    {
        foreach (config('payroll.class_rates') as $name => [$fee, $bonus]) {
            DB::table('gym_classes')->where('name', $name)->update(['teaching_fee' => $fee, 'on_time_bonus' => $bonus]);
        }

        DB::statement('UPDATE class_sessions s JOIN gym_classes c ON c.id = s.gym_class_id SET s.teaching_fee = c.teaching_fee, s.on_time_bonus = c.on_time_bonus');
        DB::table('pt_session_records')->update(['commission_amount' => config('payroll.defaults.pt_rate')]);
    }
};
