<?php

use Illuminate\Support\Facades\Route;

// Backend chỉ cung cấp API; giao diện nằm ở fitcore-frontend.
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'type' => 'api']))->name('home');
