<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mỗi huấn luyện viên một dòng cho một ngày; ngày không có dòng là chưa chấm.
        Schema::create('trainer_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trainer_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->string('status', 20);
            $table->time('check_in')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['trainer_id', 'work_date']);
            $table->index('work_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trainer_attendances');
    }
};
