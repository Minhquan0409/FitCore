<?php

namespace Tests\Unit;

use App\Support\VietnameseMoney;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VietnameseMoneyTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_it_reads_an_amount_in_vietnamese(string $amount, string $words): void
    {
        $this->assertSame($words, VietnameseMoney::inWords($amount));
    }

    public static function amounts(): array
    {
        return [
            ['0.00', 'Không đồng'],
            ['5.00', 'Năm đồng'],
            ['15.00', 'Mười lăm đồng'],
            ['21.00', 'Hai mươi mốt đồng'],
            ['105.00', 'Một trăm linh năm đồng'],
            ['500000.00', 'Năm trăm nghìn đồng'],
            ['1050000.00', 'Một triệu không trăm năm mươi nghìn đồng'],
            ['1000005.00', 'Một triệu không trăm linh năm đồng'],
            ['2000000000.00', 'Hai tỷ đồng'],
            ['1000500000.00', 'Một tỷ năm trăm nghìn đồng'],
            ['9999999999.00', 'Chín tỷ chín trăm chín mươi chín triệu chín trăm chín mươi chín nghìn chín trăm chín mươi chín đồng'],
            ['1500.50', 'Một nghìn năm trăm phẩy năm đồng'],
            ['10.05', 'Mười phẩy không năm đồng'],
        ];
    }
}
