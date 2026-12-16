<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Support\YouTube;
use Illuminate\Database\Seeder;

/**
 * Thư viện bài tập kèm hướng dẫn và video. Chạy lại nhiều lần không tạo bản ghi trùng; chỉ điền những ô còn trống,
 * không ghi đè nội dung đã được sửa trên giao diện và không đổi trạng thái.
 */
class ExerciseCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $videos = require __DIR__.'/data/exercise_videos.php';

        foreach (require __DIR__.'/data/exercises.php' as [$name, $group, $description, $instructions]) {
            $exercise = Exercise::firstOrNew(['name' => $name]);

            $fields = [
                'muscle_group' => $group,
                'description' => $description,
                'instructions' => $instructions,
                'video_url' => isset($videos[$name]) ? YouTube::watchUrl($videos[$name]) : null,
            ];

            foreach ($fields as $field => $value) {
                if (blank($exercise->{$field})) {
                    $exercise->{$field} = $value;
                }
            }

            $exercise->save();
        }
    }
}
