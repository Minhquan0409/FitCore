<?php

namespace App\Services\Ai;

use Closure;

/**
 * Nhà cung cấp mô hình ngôn ngữ cho trợ lý chat. Mỗi nhà cung cấp tự lo định dạng yêu cầu/phản hồi
 * và vòng gọi công cụ của mình, để phần còn lại của hệ thống không phụ thuộc định dạng của bên ngoài.
 */
interface ChatProvider
{
    /**
     * Trả lời một câu hỏi, gọi công cụ khi mô hình yêu cầu.
     *
     * @param  list<array{question: string, reply: string}>  $history  các lượt trước, cũ nhất trước, chỉ dạng chữ
     * @param  list<array{name: string, description: string, parameters: array}>  $tools  khai báo công cụ
     * @param  Closure(string, array<string, mixed>): array<string, mixed>  $runTool  chạy công cụ theo tên và tham số
     *
     * @throws ChatProviderException khi dịch vụ không trả lời được (mất kết nối, hết hạn mức, phản hồi sai dạng...)
     */
    public function answer(string $system, array $history, string $question, array $tools, Closure $runTool): ProviderAnswer;
}
