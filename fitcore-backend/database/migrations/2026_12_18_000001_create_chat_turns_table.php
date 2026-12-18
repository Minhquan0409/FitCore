<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mỗi dòng là một lượt hỏi đã gọi tới dịch vụ AI. Vừa là lịch sử hội thoại, vừa là bộ đếm hạn mức.
        Schema::create('chat_turns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->text('question');
            $table->text('reply')->nullable();
            $table->string('status', 20);
            $table->unsignedTinyInteger('tool_calls')->default(0);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['member_id', 'created_at']);
            $table->index('created_at');
        });

        // Thời điểm hội viên đồng ý để dữ liệu tập luyện của mình được gửi tới dịch vụ AI; null là chưa đồng ý.
        Schema::table('members', function (Blueprint $table) {
            $table->timestamp('ai_consent_at')->nullable()->after('joined_at');
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('ai_consent_at');
        });

        Schema::dropIfExists('chat_turns');
    }
};
