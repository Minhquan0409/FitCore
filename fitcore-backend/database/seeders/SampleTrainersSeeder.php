<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\TrainerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 9 huấn luyện viên mẫu (trainer02..trainer10@gmail.com) để demo.
 * Email đã tồn tại được bỏ qua nên chạy lại không tạo bản ghi trùng.
 *
 * php artisan db:seed --class=SampleTrainersSeeder
 */
class SampleTrainersSeeder extends Seeder
{
    /** [họ tên, số điện thoại, chuyên môn, số năm kinh nghiệm, giới thiệu] */
    private const TRAINERS = [
        ['Nguyễn Minh Đức', '0912458763', 'Tăng cơ, thể hình', 8, 'Hướng dẫn kỹ thuật các bài nâng tạ cơ bản và xây dựng lộ trình tăng cơ.'],
        ['Trần Thu Trang', '0987135246', 'Yoga', 6, 'Tập trung vào độ dẻo, hơi thở và chỉnh tư thế cho người mới bắt đầu.'],
        ['Lê Hoàng Nam', '0368924175', 'Kickboxing', 7, 'Dạy kỹ thuật đấm đá căn bản, phản xạ và thể lực đối kháng.'],
        ['Phạm Khánh Linh', '0703586219', 'Zumba', 4, 'Lớp nhảy năng động giúp đốt mỡ và cải thiện sức bền.'],
        ['Vũ Quang Huy', '0856247931', 'Giảm mỡ, cardio', 5, 'Thiết kế buổi tập cường độ cao kết hợp theo dõi cân nặng định kỳ.'],
        ['Đỗ Ngọc Anh', '0936718452', 'Pilates, phục hồi vận động', 9, 'Cải thiện cơ trung tâm và hỗ trợ tập lại sau thời gian nghỉ dài.'],
        ['Bùi Tiến Dũng', '0975263814', 'Powerlifting', 10, 'Huấn luyện ba bài squat, bench press và deadlift theo chu kỳ.'],
        ['Hoàng Mai Phương', '0339152687', 'Yoga, giãn cơ', 3, 'Các buổi tập nhẹ nhàng phù hợp dân văn phòng ít vận động.'],
        ['Đặng Tuấn Anh', '0824639175', 'Thể lực tổng hợp', 2, 'Rèn sức mạnh, sức bền và sự linh hoạt bằng các bài tập chức năng.'],
    ];

    public function run(TrainerService $trainers): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Không được nạp dữ liệu mẫu vào môi trường production.');
        }

        $password = env('SEED_PASSWORD', 'password');

        DB::transaction(function () use ($trainers, $password) {
            foreach (self::TRAINERS as $index => [$name, $phone, $specialization, $years, $bio]) {
                $email = sprintf('trainer%02d@gmail.com', $index + 2);

                if (User::query()->where('email', $email)->exists()) {
                    continue;
                }

                $trainers->create([
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'password' => $password,
                    'specialization' => $specialization,
                    'experience_years' => $years,
                    'bio' => $bio,
                ]);
            }
        });
    }
}
