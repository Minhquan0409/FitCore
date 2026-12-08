<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiTest extends TestCase
{
    public function test_root_describes_the_api(): void
    {
        $this->get('/')->assertOk()->assertExactJson(['name' => config('app.name'), 'type' => 'api']);
    }

    public function test_meta_returns_labels_for_the_frontend(): void
    {
        $this->getJson(route('api.meta'))
            ->assertOk()
            ->assertJsonPath('payment_methods.0', ['value' => 'cash', 'label' => 'Tiền mặt', 'color' => 'secondary'])
            ->assertJsonCount(5, 'payment_statuses');
    }

    public function test_invalid_data_returns_vietnamese_errors(): void
    {
        $this->postJson(route('api.ui.validate'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Vui lòng nhập họ tên.', 'method']);
    }

    public function test_valid_data_is_accepted(): void
    {
        $this->postJson(route('api.ui.validate'), ['name' => 'An', 'method' => 'cash'])->assertOk();
        $this->postJson(route('api.ui.confirm'))->assertOk();
    }

    public function test_unknown_api_path_returns_json_404(): void
    {
        $this->get('/api/khong-ton-tai')->assertNotFound()->assertHeader('content-type', 'application/json');
    }

    public function test_cors_only_allows_the_frontend_origin(): void
    {
        $this->getJson(route('api.meta'), ['Origin' => 'https://trang-la.example'])
            ->assertHeader('Access-Control-Allow-Origin', config('app.frontend_url'));
    }
}
