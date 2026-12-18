<?php

// Trợ lý chat AI cho hội viên. Mặc định TẮT; bật bằng AI_CHAT_ENABLED=true sau khi đã có khóa API trong .env.
// Gói miễn phí của Google dùng nội dung gửi lên để cải thiện sản phẩm, nên chỉ chạy thử với dữ liệu giả.
return [

    'chat' => [
        'enabled' => (bool) env('AI_CHAT_ENABLED', false),

        // Nhà cung cấp đang dùng; hiện chỉ có "gemini".
        'provider' => env('AI_CHAT_PROVIDER', 'gemini'),

        'gemini' => [
            'key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'timeout' => (int) env('GEMINI_TIMEOUT', 25),
            'max_output_tokens' => 1024,
            'thinking_level' => 'low',
        ],

        // Hạn mức theo gói miễn phí của Google (15 lượt/phút, 500 lượt/ngày) chia cho nhiều lần gọi mỗi câu hỏi,
        // nên giữ thấp hơn nhiều. Câu hỏi nhanh (nút gợi ý) không tính vào các con số này.
        'limits' => [
            'global_per_minute' => (int) env('AI_CHAT_GLOBAL_PER_MINUTE', 6),
            'global_per_day' => (int) env('AI_CHAT_GLOBAL_PER_DAY', 200),
            'member_per_minute' => (int) env('AI_CHAT_MEMBER_PER_MINUTE', 3),
            'member_per_day' => (int) env('AI_CHAT_MEMBER_PER_DAY', 20),
        ],

        // Số lần mô hình được gọi công cụ liên tiếp trong một câu hỏi.
        'max_tool_rounds' => 3,

        'max_question_length' => 500,

        // Số lượt gần nhất gửi kèm (chỉ dạng chữ) để mô hình hiểu câu hỏi nối tiếp.
        'history_turns' => 5,

        // Lịch sử hội thoại tự xóa sau số ngày này.
        'retention_days' => 30,
    ],

];
