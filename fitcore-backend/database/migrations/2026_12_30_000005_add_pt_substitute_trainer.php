<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dạy thay: trainer_id là người dạy buổi đó, original_trainer_id là huấn luyện viên chính (null = không dạy thay). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pt_appointments', function (Blueprint $table) {
            $table->foreignId('original_trainer_id')->nullable()->after('trainer_id')->constrained('trainers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pt_appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('original_trainer_id');
        });
    }
};
