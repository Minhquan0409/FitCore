<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Thông báo nội bộ lưu ở bảng notifications. Mọi loại thông báo dùng chung một class,
 * phân biệt bằng $kind; thêm kênh email (P2) chỉ cần bổ sung vào via().
 */
class InAppNotification extends Notification
{
    public const KIND_ANNOUNCEMENT = 'announcement';

    public function __construct(
        public string $kind,
        public string $title,
        public string $body,
        /** Đường dẫn trong giao diện React, ví dụ /my/classes. */
        public ?string $link = null,
        /** Tên người gửi, chỉ có với thông báo do Admin hoặc Trainer soạn. */
        public ?string $sender = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'link' => $this->link,
            'sender' => $this->sender,
        ];
    }
}
