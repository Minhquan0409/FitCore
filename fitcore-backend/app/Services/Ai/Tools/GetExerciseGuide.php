<?php

namespace App\Services\Ai\Tools;

use App\Enums\CatalogStatus;
use App\Models\Exercise;
use App\Models\Member;
use App\Services\Ai\ChatTool;

/** Hướng dẫn thực hiện một bài tập trong danh mục bài tập của phòng gym. */
class GetExerciseGuide extends ChatTool
{
    private const LIMIT = 3;

    public function name(): string
    {
        return 'get_exercise_guide';
    }

    public function description(): string
    {
        return 'Tra cứu bài tập trong danh mục của phòng gym theo tên bài tập hoặc theo nhóm cơ: mô tả, các bước thực hiện và video hướng dẫn (nếu có). '
            .'Trả về tối đa 3 bài khớp nhất.';
    }

    public function parameters(): array
    {
        return $this->schema([
            'name' => ['type' => 'string', 'description' => 'Tên bài tập hoặc một phần tên (ví dụ "squat"), hoặc tên nhóm cơ: Ngực, Lưng, Chân, Mông, Vai, Tay, Bụng, Toàn thân, Tim mạch.'],
        ], ['name']);
    }

    public function run(Member $member, array $input): array
    {
        $name = $this->text($input, 'name', 60);

        if ($name === null) {
            return ['error' => 'Thiếu tên bài tập cần tra cứu.'];
        }

        $like = '%'.addcslashes($name, '%_\\').'%';
        $exercises = Exercise::query()
            ->where('status', CatalogStatus::Active)
            ->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('muscle_group', 'like', $like))
            ->orderByRaw('name = ? desc', [$name])
            ->orderByRaw('name like ? desc', [$like])
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get();

        if ($exercises->isEmpty()) {
            return ['exercises' => [], 'message' => "Không tìm thấy bài tập hay nhóm cơ nào khớp \"{$name}\" trong danh mục."];
        }

        return ['exercises' => $exercises->map(fn (Exercise $exercise) => [
            'name' => $exercise->name,
            'muscle_group' => $exercise->muscle_group,
            'description' => $exercise->description,
            'instructions' => $exercise->instructions,
            // Chỉ đưa liên kết video hợp lệ (nhận ra được mã video).
            'video_url' => $exercise->video_id !== null ? $exercise->video_url : null,
        ])->all()];
    }

    public function cards(array $result): array
    {
        $withVideo = array_filter($result['exercises'] ?? [], fn (array $exercise) => ! empty($exercise['video_url']));

        return array_values(array_map(fn (array $exercise) => [
            'type' => 'exercise',
            'title' => $exercise['name'],
            'muscle_group' => $exercise['muscle_group'],
            'video_url' => $exercise['video_url'],
        ], $withVideo));
    }
}
