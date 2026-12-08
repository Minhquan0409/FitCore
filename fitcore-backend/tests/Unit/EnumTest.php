<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EnumTest extends TestCase
{
    public static function enumProvider(): array
    {
        $files = glob(__DIR__.'/../../app/Enums/*.php');

        return array_combine(
            array_map(fn (string $file) => basename($file, '.php'), $files),
            array_map(fn (string $file) => ['App\\Enums\\'.basename($file, '.php')], $files),
        );
    }

    #[DataProvider('enumProvider')]
    public function test_every_case_has_a_label_and_a_color(string $enum): void
    {
        foreach ($enum::cases() as $case) {
            $this->assertNotSame('', $case->label());
            $this->assertNotSame('', $case->color());
        }
    }
}
