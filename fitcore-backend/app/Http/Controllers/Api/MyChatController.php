<?php

namespace App\Http\Controllers\Api;

use App\Enums\ChatTurnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\AskChatRequest;
use App\Http\Requests\Chat\QuickAnswerRequest;
use App\Models\Member;
use App\Services\Ai\ChatConsentService;
use App\Services\Ai\ChatException;
use App\Services\Ai\ChatService;
use App\Services\Ai\QuickAnswers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Trợ lý chat của chính hội viên đang đăng nhập; không nhận ID hội viên từ trình duyệt. */
class MyChatController extends Controller
{
    private const HISTORY_LIMIT = 20;

    public function __construct(
        private QuickAnswers $quickAnswers,
        private ChatService $chat,
        private ChatConsentService $consents,
    ) {}

    /** Trạng thái để giao diện biết nên hiện khung hỏi tự do, hộp xin đồng ý hay chỉ các nút hỏi nhanh. */
    public function status(Request $request): JsonResponse
    {
        $member = $this->member($request);

        return response()->json(['data' => [
            'enabled' => (bool) config('ai.chat.enabled'),
            'consented' => $member->ai_consent_at !== null,
            'consented_at' => $member->ai_consent_at,
            'max_question_length' => (int) config('ai.chat.max_question_length'),
        ]]);
    }

    /** Các nút hỏi nhanh. */
    public function quickActions(): JsonResponse
    {
        return response()->json(['data' => $this->quickAnswers->actions()]);
    }

    /** Trả lời một câu hỏi nhanh từ database, không gọi dịch vụ AI. */
    public function quick(QuickAnswerRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->quickAnswers->answer($request->validated('key'), $this->member($request))]);
    }

    /** Hội viên đồng ý cho dữ liệu tập luyện của mình được gửi tới dịch vụ AI. */
    public function giveConsent(Request $request): JsonResponse
    {
        $member = $this->member($request);
        $this->consents->give($member);

        return response()->json(['data' => ['consented' => true, 'consented_at' => $member->ai_consent_at]]);
    }

    /** Rút lại đồng ý và xóa lịch sử hội thoại đã lưu. */
    public function withdrawConsent(Request $request): JsonResponse
    {
        $this->consents->withdraw($this->member($request));

        return response()->json(['data' => ['consented' => false, 'consented_at' => null]]);
    }

    /** Các câu hỏi và trả lời gần nhất, cũ nhất trước. */
    public function history(Request $request): JsonResponse
    {
        $turns = $this->member($request)->chatTurns()
            ->where('status', ChatTurnStatus::Answered)
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get(['id', 'question', 'reply', 'created_at'])
            ->reverse()
            ->values();

        return response()->json(['data' => $turns]);
    }

    /** Hỏi trợ lý AI một câu tự do. */
    public function ask(AskChatRequest $request): JsonResponse
    {
        try {
            $answer = $this->chat->ask($this->member($request), $request->validated('message'));
        } catch (ChatException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->reason], $e->status);
        }

        return response()->json(['data' => [
            'id' => $answer['turn']->id,
            'reply' => $answer['reply'],
            'cards' => $answer['cards'],
        ]]);
    }

    private function member(Request $request): Member
    {
        return $request->user()->member ?? abort(404);
    }
}
