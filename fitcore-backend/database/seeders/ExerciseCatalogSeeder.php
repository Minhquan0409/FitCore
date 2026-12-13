<?php

namespace Database\Seeders;

use App\Models\Exercise;
use Illuminate\Database\Seeder;

/**
 * Thư viện bài tập kèm hướng dẫn. Chạy lại nhiều lần không tạo bản ghi trùng; chỉ điền những ô còn trống,
 * không ghi đè nội dung đã được sửa trên giao diện và không đổi trạng thái.
 */
class ExerciseCatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach (require __DIR__.'/data/exercises.php' as [$name, $group, $description, $instructions]) {
            $exercise = Exercise::firstOrNew(['name' => $name]);

            foreach (['muscle_group' => $group, 'description' => $description, 'instructions' => $instructions] as $field => $value) {
                if (blank($exercise->{$field})) {
                    $exercise->{$field} = $value;
                }
            }

            $exercise->save();
        }
    }
}
