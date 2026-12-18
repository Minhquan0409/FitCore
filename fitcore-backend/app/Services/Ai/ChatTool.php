<?php

namespace App\Services\Ai;

use App\Models\Member;
use stdClass;

/**
 * Một công cụ trợ lý chat được phép gọi để đọc dữ liệu của chính hội viên đang trò chuyện.
 *
 * Quy tắc chung cho mọi công cụ:
 * - Chỉ đọc, không ghi dữ liệu.
 * - Hội viên luôn là $member do hệ thống truyền vào; không công cụ nào nhận ID hội viên từ mô hình.
 * - $input do mô hình sinh ra nên không đáng tin: công cụ tự kiểm tra kiểu và giới hạn độ dài.
 * - Kết quả không chứa họ tên, email, điện thoại, địa chỉ hay ngày sinh của hội viên.
 */
abstract class ChatTool
{
    /** Tên công cụ ở dạng snake_case, duy nhất trong hệ thống. */
    abstract public function name(): string;

    /** Mô tả để mô hình biết khi nào nên gọi công cụ này. */
    abstract public function description(): string;

    /** JSON Schema của tham số; dựng bằng schema(). */
    abstract public function parameters(): array;

    /**
     * Dữ liệu trả về cho mô hình. Lỗi do tham số sai được trả về dạng ['error' => '...']
     * để mô hình tự sửa và gọi lại, không ném ngoại lệ.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    abstract public function run(Member $member, array $input): array;

    /**
     * Thẻ hiển thị cho người dùng, rút từ kết quả của run(). Mặc định không có thẻ.
     *
     * @param  array<string, mixed>  $result
     * @return list<array<string, mixed>>
     */
    public function cards(array $result): array
    {
        return [];
    }

    /** @return array{name: string, description: string, parameters: array} */
    public function declaration(): array
    {
        return ['name' => $this->name(), 'description' => $this->description(), 'parameters' => $this->parameters()];
    }

    /**
     * Schema kiểu object. Khi không có thuộc tính, "properties" phải được mã hóa thành {} chứ không phải [];
     * API của Gemini từ chối mảng rỗng.
     *
     * @param  array<string, array<string, mixed>>  $properties
     * @param  list<string>  $required
     */
    protected function schema(array $properties = [], array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties === [] ? new stdClass : $properties];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /** Chuỗi đã cắt khoảng trắng và giới hạn độ dài; null nếu thiếu, không phải chuỗi hoặc rỗng. */
    protected function text(array $input, string $key, int $maxLength): ?string
    {
        $value = $input[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $maxLength);
    }

    /** Số nguyên (chấp nhận cả chuỗi số như "2"); null nếu thiếu hoặc không phải số nguyên. */
    protected function integer(array $input, string $key): ?int
    {
        $value = $input[$key] ?? null;

        return is_numeric($value) && (int) $value == $value ? (int) $value : null;
    }
}
