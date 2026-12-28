<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lịch hẹn PT. Chỉ lịch "hoàn thành" mới có bản ghi buổi đã trừ.
        Schema::create('pt_appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('trainer_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20)->default('scheduled');
            $table->string('note')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('pt_session_record_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();

            $table->index('starts_at');
            $table->index(['trainer_id', 'starts_at']);
            $table->index(['member_id', 'starts_at']);
        });

        DB::statement('ALTER TABLE pt_appointments ADD CONSTRAINT chk_pt_appointments_time CHECK (ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pt_appointments');
    }
};
