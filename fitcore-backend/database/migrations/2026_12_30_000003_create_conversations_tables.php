<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Chat hỗ trợ giữa hội viên và phòng tập: mỗi hội viên một hội thoại, Admin nào cũng trả lời được.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->unique()->constrained()->restrictOnDelete();
            // Mốc đã đọc: id tin mới nhất mà mỗi phía đã xem. Các Admin dùng chung một mốc.
            $table->unsignedBigInteger('member_read_id')->default(0);
            $table->unsignedBigInteger('staff_read_id')->default(0);
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->boolean('from_member');
            // Mã do trình duyệt tạo cho mỗi tin, để gửi lại sau lỗi mạng không lưu thành hai tin.
            $table->string('client_id', 36);
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['conversation_id', 'sender_id', 'client_id'], 'conversation_messages_client_unique');
            $table->index(['conversation_id', 'id']);
            $table->index(['from_member', 'conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
    }
};
