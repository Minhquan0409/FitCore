<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->dateTime('checked_in_at');
            $table->dateTime('checked_out_at')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'checked_in_at']);
            $table->index('checked_in_at');
        });
        DB::statement('ALTER TABLE attendances ADD CONSTRAINT chk_attendances_time CHECK (checked_out_at IS NULL OR checked_out_at >= checked_in_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
