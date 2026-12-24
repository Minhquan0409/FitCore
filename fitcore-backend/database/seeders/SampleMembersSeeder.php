<?php

namespace Database\Seeders;

use App\Enums\Gender;
use App\Models\User;
use App\Services\MemberService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * 100 hội viên mẫu (member03..member102@gmail.com) để demo danh sách, tìm kiếm và phân trang.
 * Email đã tồn tại được bỏ qua nên chạy lại không tạo bản ghi trùng.
 *
 * php artisan db:seed --class=SampleMembersSeeder
 */
class SampleMembersSeeder extends Seeder
{
    private const FAMILY_NAMES = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Vũ', 'Đặng', 'Bùi', 'Đỗ', 'Hồ', 'Ngô', 'Dương', 'Phan', 'Trịnh', 'Đinh'];

    private const MALE_NAMES = ['Văn An', 'Đức Anh', 'Quốc Bảo', 'Gia Bách', 'Minh Châu', 'Đình Cường', 'Tiến Dũng', 'Anh Duy', 'Thành Đạt', 'Hải Đăng', 'Trường Giang', 'Mạnh Hà', 'Trung Hiếu', 'Huy Hoàng', 'Quang Huy', 'Tuấn Hưng', 'Duy Khánh', 'Đăng Khoa', 'Trung Kiên', 'Tùng Lâm', 'Hoàng Long', 'Đức Mạnh', 'Nhật Minh', 'Hoài Nam', 'Trọng Nghĩa', 'Hồng Phong', 'Thiên Phú', 'Minh Quang', 'Thái Sơn', 'Công Thành', 'Đức Thắng', 'Quốc Toản', 'Anh Tuấn', 'Thanh Tùng', 'Quốc Việt'];

    private const FEMALE_NAMES = ['Ngọc Anh', 'Lan Anh', 'Minh Ánh', 'Ngọc Bích', 'Bảo Châu', 'Linh Chi', 'Ngọc Diệp', 'Thùy Dương', 'Hương Giang', 'Thu Hà', 'Thúy Hằng', 'Thu Hiền', 'Thanh Hoa', 'Thu Hương', 'Khánh Huyền', 'Mai Lan', 'Diệu Linh', 'Phương Linh', 'Khánh Ly', 'Xuân Mai', 'Trà My', 'Hồng Nhung', 'Bích Ngọc', 'Minh Nguyệt', 'Kiều Oanh', 'Hà Phương', 'Thu Phương', 'Như Quỳnh', 'Thanh Tâm', 'Phương Thảo', 'Anh Thư', 'Thu Trang', 'Cẩm Tú', 'Tường Vy', 'Hải Yến'];

    private const STREETS = ['phố Huế', 'phố Bạch Mai', 'phố Bà Triệu', 'phố Kim Mã', 'phố Đội Cấn', 'phố Khâm Thiên', 'phố Tôn Đức Thắng', 'phố Chùa Bộc', 'phố Thái Hà', 'phố Vọng', 'phố Minh Khai', 'phố Lĩnh Nam', 'phố Tam Trinh', 'phố Định Công', 'phố Khương Trung', 'phố Quan Nhân', 'phố Trung Kính', 'phố Hồ Tùng Mậu', 'phố Lạc Long Quân', 'phố Ngọc Lâm', 'đường Giải Phóng', 'đường Trường Chinh', 'đường Nguyễn Trãi', 'đường Láng', 'đường Cầu Giấy', 'đường Xuân Thủy', 'đường Phạm Văn Đồng', 'đường Nguyễn Xiển', 'đường Âu Cơ', 'đường Nguyễn Văn Cừ'];

    private const PHONE_PREFIXES = ['032', '033', '035', '036', '038', '070', '076', '079', '081', '083', '085', '086', '088', '090', '091', '093', '096', '097', '098'];

    public function run(MemberService $members): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Không được nạp dữ liệu mẫu vào môi trường production.');
        }

        // Hạt giống cố định để mỗi lần sinh ra cùng một bộ dữ liệu.
        $random = new Randomizer(new Mt19937(2026));
        $password = env('SEED_PASSWORD', 'password');
        $latestJoin = today()->min(Carbon::create(2026, 12, 31));
        $names = [];
        $phones = User::query()->whereNotNull('phone')->pluck('phone')->flip()->all();

        DB::transaction(function () use ($members, $random, $password, $latestJoin, &$names, &$phones) {
            for ($number = 3; $number <= 102; $number++) {
                $gender = $number % 2 === 0 ? Gender::Female : Gender::Male;
                $givenNames = $gender === Gender::Male ? self::MALE_NAMES : self::FEMALE_NAMES;

                do {
                    $name = $this->pick($random, self::FAMILY_NAMES).' '.$this->pick($random, $givenNames);
                } while (isset($names[$name]));
                $names[$name] = true;

                do {
                    $phone = $this->pick($random, self::PHONE_PREFIXES).sprintf('%07d', $random->getInt(0, 9999999));
                } while (isset($phones[$phone]));
                $phones[$phone] = true;

                $birthday = Carbon::create(1976, 1, 1)->addDays($random->getInt(0, 11688));
                $joinedAt = Carbon::create(2026, 1, 1)->addDays($random->getInt(0, $latestJoin->dayOfYear - 1));
                $address = $random->getInt(1, 250).' '.$this->pick($random, self::STREETS).', Hà Nội';
                $email = sprintf('member%02d@gmail.com', $number);

                // Vẫn rút đủ số ngẫu nhiên ở trên để bản ghi sau không đổi khi bỏ qua bản ghi này.
                if (User::query()->where('email', $email)->exists()) {
                    continue;
                }

                $members->create([
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'password' => $password,
                    'gender' => $gender->value,
                    'date_of_birth' => $birthday->toDateString(),
                    'address' => $address,
                    'joined_at' => $joinedAt->toDateString(),
                ]);
            }
        });
    }

    private function pick(Randomizer $random, array $items): string
    {
        return $items[$random->getInt(0, count($items) - 1)];
    }
}
