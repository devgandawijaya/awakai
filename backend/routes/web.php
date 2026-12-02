<?php

use App\Http\Controllers\OpenApiController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => 'AwakAi Backend API',
        'status' => 'operational',
        'docs' => '/docs',
        'openapi' => '/api/v1/openapi.json',
    ]);
});

Route::get('/docs', [OpenApiController::class, 'ui']);
