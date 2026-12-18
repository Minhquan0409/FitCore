<?php

namespace App\Services\Ai;

use RuntimeException;

/** Câu hỏi bị từ chối hoặc không trả lời được; $reason là mã để giao diện phân biệt, $status là mã HTTP. */
class ChatException extends RuntimeException
{
    public const DISABLED = 'chat_disabled';

    public const CONSENT_REQUIRED = 'consent_required';

    public const MEMBER_LIMIT = 'member_limit';

    public const BUSY = 'ai_busy';

    public const UNAVAILABLE = 'ai_unavailable';

    private function __construct(string $message, public readonly string $reason, public readonly int $status)
    {
        parent::__construct($message);
    }

    public static function disabled(): self
    {
        return new self('Trợ lý chat hiện chưa được bật. Bạn vẫn có thể dùng các nút hỏi nhanh.', self::DISABLED, 503);
    }

    public static function consentRequired(): self
    {
        return new self('Bạn cần đồng ý chia sẻ dữ liệu tập luyện với dịch vụ AI trước khi dùng trợ lý.', self::CONSENT_REQUIRED, 403);
    }

    public static function memberLimit(string $window): self
    {
        return new self("Bạn đã hỏi quá nhiều {$window}. Hãy thử lại sau hoặc dùng các nút hỏi nhanh.", self::MEMBER_LIMIT, 429);
    }

    public static function busy(): self
    {
        return new self('Trợ lý đang quá tải. Hãy thử lại sau ít phút hoặc dùng các nút hỏi nhanh.', self::BUSY, 429);
    }

    public static function unavailable(): self
    {
        return new self('Trợ lý tạm thời không trả lời được. Bạn vẫn có thể dùng các nút hỏi nhanh.', self::UNAVAILABLE, 503);
    }
}
