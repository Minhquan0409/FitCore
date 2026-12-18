<?php

namespace Tests\Support;

use App\Services\Ai\ChatProvider;
use App\Services\Ai\ChatProviderException;
use App\Services\Ai\ProviderAnswer;
use Closure;

/** Nhà cung cấp AI giả cho test: trả kịch bản định sẵn và ghi lại các lần được gọi, không có kết nối mạng. */
class FakeChatProvider implements ChatProvider
{
    /** @var list<array{system: string, history: array, question: string, tools: array}> */
    public array $calls = [];

    /** @param  Closure(string, Closure): (ProviderAnswer|string)|null  $script  nhận câu hỏi và hàm chạy công cụ */
    public function __construct(private ?Closure $script = null) {}

    public static function replying(string $text): self
    {
        return new self(fn () => new ProviderAnswer($text, 100, 20));
    }

    public static function failing(string $message = 'Gemini trả về HTTP 500'): self
    {
        return new self(fn () => throw new ChatProviderException($message));
    }

    public function answer(string $system, array $history, string $question, array $tools, Closure $runTool): ProviderAnswer
    {
        $this->calls[] = compact('system', 'history', 'question', 'tools');

        $result = $this->script === null ? new ProviderAnswer('Xin chào!') : ($this->script)($question, $runTool);

        return is_string($result) ? new ProviderAnswer($result) : $result;
    }
}
