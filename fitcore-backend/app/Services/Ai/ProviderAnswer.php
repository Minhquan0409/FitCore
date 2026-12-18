<?php

namespace App\Services\Ai;

/** Kết quả một câu trả lời từ nhà cung cấp AI. */
final readonly class ProviderAnswer
{
    public function __construct(
        public string $text,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}
}
