<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lý do phân người dạy thay; chỉ có giá trị khi buổi đang được dạy thay. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pt_appointments', function (Blueprint $table) {
            $table->string('substitute_reason')->nullable()->after('original_trainer_id');
        });
    }

    public function down(): void
    {
        Schema::table('pt_appointments', function (Blueprint $table) {
            $table->dropColumn('substitute_reason');
        });
    }
};
