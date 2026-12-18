<?php

namespace App\Services\Ai\Providers;

use App\Services\Ai\ChatProvider;
use App\Services\Ai\ChatProviderException;
use App\Services\Ai\ProviderAnswer;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use stdClass;

/**
 * Adapter cho Gemini Interactions API (POST /interactions, không lưu hội thoại phía Google).
 *
 * Những điều đã kiểm chứng với API thật và phải giữ đúng:
 * - Trong một câu hỏi, các bước mô hình trả về (kể cả khối "thought") phải được gửi lại nguyên vẹn khi trả kết quả
 *   công cụ; bỏ "thought" sẽ bị 400 thiếu thought_signature.
 * - "arguments" rỗng phải gửi lại là object {}; PHP giải mã {} thành [] nên cần ép về stdClass.
 * - Sang câu hỏi mới, lịch sử chỉ gồm chữ vẫn được chấp nhận.
 */
class GeminiProvider implements ChatProvider
{
    public function answer(string $system, array $history, string $question, array $tools, Closure $runTool): ProviderAnswer
    {
        $key = config('ai.chat.gemini.key');

        if (! is_string($key) || $key === '') {
            throw new ChatProviderException('Chưa cấu hình GEMINI_API_KEY.');
        }

        $maxRounds = (int) config('ai.chat.max_tool_rounds');
        $steps = $this->historySteps($history);
        $steps[] = $this->userStep($question);
        $inputTokens = 0;
        $outputTokens = 0;

        for ($round = 0; $round <= $maxRounds; $round++) {
            $reply = $this->send($key, $system, $tools, $steps);

            $usage = $reply['usage'] ?? [];
            $inputTokens += (int) ($usage['total_input_tokens'] ?? 0);
            $outputTokens += (int) ($usage['total_output_tokens'] ?? 0) + (int) ($usage['total_thought_tokens'] ?? 0);

            $returned = $this->normalizeSteps($reply['steps'] ?? []);
            $calls = array_values(array_filter($returned, fn ($step) => ($step['type'] ?? null) === 'function_call'));

            if ($calls === []) {
                $text = $this->text($returned);

                if ($text === '') {
                    throw new ChatProviderException('Gemini không trả về nội dung (status: '.($reply['status'] ?? '?').').');
                }

                return new ProviderAnswer($text, $inputTokens, $outputTokens);
            }

            if ($round === $maxRounds) {
                throw new ChatProviderException("Mô hình vẫn gọi công cụ sau {$maxRounds} vòng.");
            }

            array_push($steps, ...$returned);

            foreach ($calls as $call) {
                $arguments = is_array($call['arguments'] ?? null) ? $call['arguments'] : [];
                $result = $runTool((string) ($call['name'] ?? ''), $arguments);

                $steps[] = [
                    'type' => 'function_result',
                    'name' => $call['name'] ?? '',
                    'call_id' => $call['id'] ?? '',
                    'result' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
                ];
            }
        }

        throw new ChatProviderException('Vòng gọi công cụ kết thúc bất thường.');
    }

    /** @return array<string, mixed> */
    private function send(string $key, string $system, array $tools, array $steps): array
    {
        $body = [
            'model' => config('ai.chat.gemini.model'),
            'store' => false,
            'system_instruction' => $system,
            'input' => $steps,
            'tools' => array_map(fn (array $tool) => ['type' => 'function', ...$tool], $tools),
            'generation_config' => [
                'max_output_tokens' => config('ai.chat.gemini.max_output_tokens'),
                'thinking_level' => config('ai.chat.gemini.thinking_level'),
            ],
        ];

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $key])
                ->connectTimeout(10)
                ->timeout((int) config('ai.chat.gemini.timeout'))
                ->acceptJson()
                ->asJson()
                ->post(rtrim(config('ai.chat.gemini.base_url'), '/').'/interactions', $body);
        } catch (ConnectionException $e) {
            throw new ChatProviderException('Không kết nối được Gemini: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new ChatProviderException($this->describeFailure($response));
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new ChatProviderException('Gemini trả về dữ liệu không phải JSON.');
        }

        return $json;
    }

    private function describeFailure(Response $response): string
    {
        $detail = $response->json('error.message');
        $detail = is_string($detail) ? mb_substr($detail, 0, 300) : 'không rõ nguyên nhân';

        return "Gemini trả về HTTP {$response->status()}: {$detail}";
    }

    /** @return list<array<string, mixed>> */
    private function historySteps(array $history): array
    {
        $steps = [];

        foreach ($history as $turn) {
            $steps[] = $this->userStep($turn['question']);
            $steps[] = ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $turn['reply']]]];
        }

        return $steps;
    }

    /** @return array{type: string, content: list<array{type: string, text: string}>} */
    private function userStep(string $text): array
    {
        return ['type' => 'user_input', 'content' => [['type' => 'text', 'text' => $text]]];
    }

    /**
     * @param  array<int, mixed>  $steps
     * @return list<array<string, mixed>>
     */
    private function normalizeSteps(array $steps): array
    {
        $normalized = [];

        foreach ($steps as $step) {
            if (! is_array($step)) {
                continue;
            }

            if (($step['type'] ?? null) === 'function_call' && ($step['arguments'] ?? []) === []) {
                $step['arguments'] = new stdClass;
            }

            $normalized[] = $step;
        }

        return $normalized;
    }

    /** @param  list<array<string, mixed>>  $steps */
    private function text(array $steps): string
    {
        $text = '';

        foreach ($steps as $step) {
            if (($step['type'] ?? null) !== 'model_output') {
                continue;
            }

            $content = $step['content'] ?? [];

            if (is_string($content)) {
                $text .= $content;

                continue;
            }

            foreach ($content as $part) {
                if (is_array($part) && ($part['type'] ?? null) === 'text') {
                    $text .= (string) ($part['text'] ?? '');
                }
            }
        }

        return trim($text);
    }
}
