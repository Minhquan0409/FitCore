<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_class_id')->constrained()->restrictOnDelete();
            $table->foreignId('trainer_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('room', 50)->nullable();
            $table->unsignedSmallInteger('capacity');
            $table->string('status', 20)->default('scheduled');
            $table->timestamps();

            $table->index('starts_at');
            $table->index(['trainer_id', 'starts_at']);
        });
        DB::statement('ALTER TABLE class_sessions ADD CONSTRAINT chk_sessions_values CHECK (capacity > 0 AND ends_at > starts_at)');

        Schema::create('class_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('booked');
            $table->dateTime('booked_at');
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['class_session_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_bookings');
        Schema::dropIfExists('class_sessions');
        Schema::dropIfExists('gym_classes');
    }
};
