<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => 'AwakAi Backend API',
        'status' => 'operational',
        'docs' => '/docs',
    ]);
});
