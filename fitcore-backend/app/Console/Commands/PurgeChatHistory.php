<?php

namespace App\Console\Commands;

use App\Models\ChatTurn;
use Illuminate\Console\Command;

/** Xóa lịch sử trò chuyện với trợ lý AI đã quá thời hạn lưu (config ai.chat.retention_days). Lịch chạy ở routes/console.php. */
class PurgeChatHistory extends Command
{
    protected $signature = 'chat:purge-history';

    protected $description = 'Xóa lịch sử trò chuyện với trợ lý AI đã quá thời hạn lưu';

    public function handle(): int
    {
        $deleted = ChatTurn::query()
            ->where('created_at', '<', now()->subDays((int) config('ai.chat.retention_days')))
            ->delete();

        $this->info("Đã xóa {$deleted} lượt trò chuyện cũ.");

        return self::SUCCESS;
    }
}
