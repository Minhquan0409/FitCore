<?php

namespace App\Services\Ai;

use App\Enums\ChatTurnStatus;
use App\Models\ChatTurn;
use App\Models\Member;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Trả lời câu hỏi tự do của hội viên bằng AI. Thứ tự kiểm tra: tính năng đã bật, hội viên đã đồng ý,
 * còn hạn mức; sau đó mới gọi nhà cung cấp. Mọi lượt đã gọi nhà cung cấp đều được ghi lại.
 */
class ChatService
{
    /** Số thẻ tối đa kèm một câu trả lời; tool có thể trả nhiều hơn nhiều so với những gì câu trả lời nhắc tới. */
    private const MAX_CARDS = 3;

    public function __construct(
        private ChatProvider $provider,
        private ChatToolbox $toolbox,
        private ChatLimiter $limiter,
        private ChatPrompt $prompt,
    ) {}

    /**
     * @return array{reply: string, cards: list<array<string, mixed>>, turn: ChatTurn}
     *
     * @throws ChatException
     */
    public function ask(Member $member, string $question): array
    {
        if (! config('ai.chat.enabled')) {
            throw ChatException::disabled();
        }

        if ($member->ai_consent_at === null) {
            throw ChatException::consentRequired();
        }

        $this->limiter->consume($member);

        $cards = [];
        $toolCalls = 0;

        $runTool = function (string $name, array $input) use ($member, &$cards, &$toolCalls): array {
            $toolCalls++;

            try {
                $result = $this->toolbox->run($name, $input, $member);
            } catch (Throwable $e) {
                // Lỗi nội bộ không đưa cho mô hình; ghi nhật ký và để mô hình báo chưa lấy được dữ liệu.
                report($e);

                return ['error' => 'Không lấy được dữ liệu lúc này.'];
            }

            foreach ($this->toolbox->cards($name, $result) as $card) {
                // Cùng một thẻ xuất hiện ở nhiều vòng gọi công cụ thì chỉ giữ một.
                $cards[$card['type'].':'.($card['id'] ?? $card['title'] ?? count($cards))] = $card;
            }

            return $result;
        };

        try {
            $answer = $this->provider->answer(
                $this->prompt->system(),
                $this->history($member),
                $question,
                $this->toolbox->declarations(),
                $runTool,
            );
        } catch (ChatProviderException $e) {
            // Không ghi nội dung câu hỏi vào nhật ký kỹ thuật.
            Log::warning('Trợ lý chat không trả lời được.', ['member_id' => $member->id, 'error' => $e->getMessage()]);

            $this->record($member, $question, null, ChatTurnStatus::Failed, $toolCalls);

            throw ChatException::unavailable();
        }

        $turn = $this->record($member, $question, $answer->text, ChatTurnStatus::Answered, $toolCalls, $answer);

        return ['reply' => $answer->text, 'cards' => array_slice(array_values($cards), 0, self::MAX_CARDS), 'turn' => $turn];
    }

    /**
     * Các lượt đã trả lời gần nhất, cũ nhất trước, chỉ dạng chữ để mô hình hiểu câu hỏi nối tiếp.
     *
     * @return list<array{question: string, reply: string}>
     */
    private function history(Member $member): array
    {
        return $member->chatTurns()
            ->where('status', ChatTurnStatus::Answered)
            ->latest('id')
            ->limit((int) config('ai.chat.history_turns'))
            ->get(['question', 'reply'])
            ->reverse()
            ->map(fn (ChatTurn $turn) => ['question' => $turn->question, 'reply' => (string) $turn->reply])
            ->values()
            ->all();
    }

    private function record(Member $member, string $question, ?string $reply, ChatTurnStatus $status, int $toolCalls, ?ProviderAnswer $answer = null): ChatTurn
    {
        return $member->chatTurns()->create([
            'question' => $question,
            'reply' => $reply,
            'status' => $status,
            'tool_calls' => min($toolCalls, 255),
            'input_tokens' => $answer?->inputTokens ?? 0,
            'output_tokens' => $answer?->outputTokens ?? 0,
        ]);
    }
}
