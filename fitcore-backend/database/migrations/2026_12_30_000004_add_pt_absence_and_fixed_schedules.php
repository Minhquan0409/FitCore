<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Báo nghỉ, buổi dạy bù và lịch PT cố định. Chỉ thêm bảng và cột. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pt_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('trainer_id')->constrained()->restrictOnDelete();
            // Thứ theo ISO: 1 = thứ Hai … 7 = Chủ nhật.
            $table->json('weekdays');
            $table->string('start_time', 5);
            $table->unsignedSmallInteger('duration_minutes');
            $table->date('starts_on');
            $table->string('status', 20)->default('pending');
            $table->string('note')->nullable();
            $table->string('reject_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['member_id', 'status']);
            $table->index('status');
        });

        Schema::table('pt_appointments', function (Blueprint $table) {
            // Hội viên báo nghỉ lúc nào (cả sớm lẫn trễ).
            $table->dateTime('member_reported_at')->nullable()->after('cancel_reason');
            // Lịch này dạy bù cho lịch nào.
            $table->foreignId('makeup_of_id')->nullable()->after('member_reported_at')->constrained('pt_appointments')->nullOnDelete();
            $table->foreignId('pt_schedule_id')->nullable()->after('makeup_of_id')->constrained('pt_schedules')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pt_appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pt_schedule_id');
            $table->dropConstrainedForeignId('makeup_of_id');
            $table->dropColumn('member_reported_at');
        });
        Schema::dropIfExists('pt_schedules');
    }
};
