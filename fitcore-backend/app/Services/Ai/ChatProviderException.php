<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Dịch vụ AI không trả lời được. Thông điệp chỉ dành cho nhật ký kỹ thuật,
 * không bao giờ hiển thị cho người dùng và không chứa khóa API.
 */
class ChatProviderException extends RuntimeException {}
