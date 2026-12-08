<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mỗi hội viên tối đa một lượt chưa check-out trong một ngày, kể cả khi hai yêu cầu chạy đồng thời.
        Schema::table('attendances', function (Blueprint $table) {
            $table->date('open_date')->nullable()
                ->virtualAs('if(checked_out_at is null, date(checked_in_at), null)');
            $table->unique(['member_id', 'open_date']);
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropUnique(['member_id', 'open_date']);
            $table->dropColumn('open_date');
        });
    }
};
