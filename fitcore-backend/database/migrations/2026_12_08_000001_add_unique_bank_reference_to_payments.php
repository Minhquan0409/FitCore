<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Một mã giao dịch ngân hàng chỉ được xác nhận một lần, kể cả khi hai yêu cầu chạy đồng thời.
        Schema::table('payments', function (Blueprint $table) {
            $table->string('confirmed_bank_reference', 100)->nullable()
                ->virtualAs("if(method = 'bank_transfer' and status in ('paid', 'refunded'), reference, null)");
            $table->unique('confirmed_bank_reference');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['confirmed_bank_reference']);
            $table->dropColumn('confirmed_bank_reference');
        });
    }
};
