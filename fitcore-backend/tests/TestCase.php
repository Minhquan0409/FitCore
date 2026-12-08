<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        // RefreshDatabase xóa sạch bảng, nên chỉ cho chạy trên database kết thúc bằng "_test".
        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Từ chối chạy test trên database \"{$database}\".");
        }

        return parent::setUpTraits();
    }
}
