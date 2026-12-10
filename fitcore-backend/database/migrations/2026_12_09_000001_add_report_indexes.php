<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Báo cáo tăng trưởng lọc và gom theo ngày tham gia.
        Schema::table('members', function (Blueprint $table) {
            $table->index('joined_at');
        });

        // Đếm gói đang hiệu lực và gói sắp hết hạn trên toàn hệ thống (không theo hội viên).
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index(['status', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['status', 'end_date']);
        });

        Schema::table('members', function (Blueprint $table) {
            $table->dropIndex(['joined_at']);
        });
    }
};
