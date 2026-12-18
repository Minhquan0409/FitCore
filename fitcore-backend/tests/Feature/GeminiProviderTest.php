<?php

namespace Tests\Feature;

use App\Services\Ai\ChatProviderException;
use App\Services\Ai\Providers\GeminiProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Adapter Gemini: định dạng yêu cầu/phản hồi của Interactions API, tất cả qua Http::fake, không gọi mạng thật. */
class GeminiProviderTest extends TestCase
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    private const KEY = 'khoa-api-gia-cho-test';

    private array $tools;

    protected function setUp(): void
    {
        parent::setUp();

        // Giống ChatTool::schema(): thuộc tính rỗng là object để mã hóa thành {}.
        $this->tools = [['name' => 'get_overview', 'description' => 'Tổng quan', 'parameters' => ['type' => 'object', 'properties' => new \stdClass]]];

        config([
            'ai.chat.gemini.key' => self::KEY,
            'ai.chat.gemini.model' => 'gemini-test',
            'ai.chat.max_tool_rounds' => 3,
        ]);
        Http::preventStrayRequests();
    }

    private function text(string $text, array $usage = []): array
    {
        return [
            'status' => 'completed',
            'usage' => $usage + ['total_input_tokens' => 50, 'total_output_tokens' => 10],
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $text]]]],
        ];
    }

    private function toolCall(string $name = 'get_overview', array|object $arguments = []): array
    {
        return [
            'status' => 'requires_action',
            'usage' => ['total_input_tokens' => 100, 'total_output_tokens' => 5, 'total_thought_tokens' => 20],
            'steps' => [
                ['type' => 'thought', 'signature' => 'chu-ky-bi-mat'],
                ['type' => 'function_call', 'id' => 'call_1', 'name' => $name, 'arguments' => $arguments],
            ],
        ];
    }

    private function answer(string $question = 'Gói tập còn bao lâu?', ?\Closure $runTool = null, array $history = [])
    {
        return (new GeminiProvider)->answer('Chỉ dẫn hệ thống', $history, $question, $this->tools, $runTool ?? fn () => []);
    }

    public function test_a_plain_answer_sends_the_expected_request_and_reads_the_text_and_usage(): void
    {
        Http::fake([self::URL => Http::response($this->text('Bạn còn 29 ngày.'))]);

        $answer = $this->answer(history: [['question' => 'Xin chào', 'reply' => 'Chào bạn!']]);

        $this->assertSame('Bạn còn 29 ngày.', $answer->text);
        $this->assertSame(50, $answer->inputTokens);
        $this->assertSame(10, $answer->outputTokens);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->url() === self::URL
                && $request->method() === 'POST'
                && $request->header('x-goog-api-key') === [self::KEY]
                && $body['model'] === 'gemini-test'
                && $body['store'] === false
                && $body['system_instruction'] === 'Chỉ dẫn hệ thống'
                && $body['tools'][0]['type'] === 'function'
                && $body['tools'][0]['name'] === 'get_overview'
                && $body['input'][0] === ['type' => 'user_input', 'content' => [['type' => 'text', 'text' => 'Xin chào']]]
                && $body['input'][1] === ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Chào bạn!']]]
                && $body['input'][2]['content'][0]['text'] === 'Gói tập còn bao lâu?'
                && str_contains($request->body(), '"properties":{}');
        });
    }

    public function test_a_tool_round_resends_the_thought_and_object_arguments_and_adds_the_result(): void
    {
        Http::fake([self::URL => Http::sequence()->push($this->toolCall())->push($this->text('Còn 29 ngày.'))]);
        $ran = [];

        $answer = $this->answer(runTool: function (string $name, array $input) use (&$ran) {
            $ran[] = [$name, $input];

            return ['days_left' => 29, 'ghi_chu' => 'còn nhiều'];
        });

        $this->assertSame('Còn 29 ngày.', $answer->text);
        $this->assertSame([['get_overview', []]], $ran);
        // Đầu vào cộng dồn qua các vòng; token suy nghĩ tính vào đầu ra.
        $this->assertSame(150, $answer->inputTokens);
        $this->assertSame(35, $answer->outputTokens);

        $requests = Http::recorded();
        $this->assertCount(2, $requests);

        $second = $requests[1][0];
        $types = array_column($second->data()['input'], 'type');
        $this->assertSame(['user_input', 'thought', 'function_call', 'function_result'], $types);
        $this->assertStringContainsString('"signature":"chu-ky-bi-mat"', $second->body());
        // "arguments" rỗng phải gửi lại là {} chứ không phải [].
        $this->assertStringContainsString('"arguments":{}', $second->body());

        $result = $second->data()['input'][3];
        $this->assertSame('get_overview', $result['name']);
        $this->assertSame('call_1', $result['call_id']);
        $this->assertSame('text', $result['result'][0]['type']);
        $this->assertSame(['days_left' => 29, 'ghi_chu' => 'còn nhiều'], json_decode($result['result'][0]['text'], true));
    }

    public function test_tool_arguments_from_the_model_are_passed_to_the_runner(): void
    {
        Http::fake([self::URL => Http::sequence()->push($this->toolCall('get_class_schedule', ['gym_class' => 'Yoga']))->push($this->text('ok'))]);
        $seen = null;

        $this->answer(runTool: function (string $name, array $input) use (&$seen) {
            $seen = [$name, $input];

            return [];
        });

        $this->assertSame(['get_class_schedule', ['gym_class' => 'Yoga']], $seen);
    }

    public function test_the_loop_stops_after_the_maximum_number_of_tool_rounds(): void
    {
        Http::fake([self::URL => Http::response($this->toolCall())]);
        $runs = 0;

        try {
            $this->answer(runTool: function () use (&$runs) {
                $runs++;

                return [];
            });
            $this->fail('Phải ném ChatProviderException.');
        } catch (ChatProviderException $e) {
            $this->assertStringContainsString('3 vòng', $e->getMessage());
        }

        $this->assertSame(3, $runs);
        Http::assertSentCount(4);
    }

    public function test_http_errors_become_provider_exceptions_without_leaking_the_key(): void
    {
        Http::fake([self::URL => Http::response(['error' => ['code' => 429, 'message' => 'Quota exceeded for metric']], 429)]);

        try {
            $this->answer();
            $this->fail('Phải ném ChatProviderException.');
        } catch (ChatProviderException $e) {
            $this->assertStringContainsString('HTTP 429', $e->getMessage());
            $this->assertStringContainsString('Quota exceeded', $e->getMessage());
            $this->assertStringNotContainsString(self::KEY, $e->getMessage());
        }
    }

    public function test_a_connection_failure_becomes_a_provider_exception(): void
    {
        Http::fake([self::URL => fn () => throw new ConnectionException('cURL error 28: timeout')]);

        $this->expectException(ChatProviderException::class);
        $this->expectExceptionMessage('Không kết nối được Gemini');

        $this->answer();
    }

    public function test_an_empty_or_malformed_reply_is_an_error(): void
    {
        foreach ([
            ['status' => 'completed', 'steps' => [['type' => 'thought', 'signature' => 'x']]],
            ['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '   ']]]]],
            ['status' => 'completed'],
        ] as $body) {
            Http::fake([self::URL => Http::response($body)]);

            try {
                $this->answer();
                $this->fail('Phải ném ChatProviderException.');
            } catch (ChatProviderException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_missing_key_fails_before_any_request(): void
    {
        config(['ai.chat.gemini.key' => '']);

        try {
            $this->answer();
            $this->fail('Phải ném ChatProviderException.');
        } catch (ChatProviderException $e) {
            $this->assertStringContainsString('GEMINI_API_KEY', $e->getMessage());
        }

        Http::assertNothingSent();
    }
}
