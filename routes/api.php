<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\AuthController;

Route::get('/test', function () {
    return response()->json([
        'status' => 'API OK',
        'project' => 'DistroZone'
    ]);
});

Route::post('/login', [AuthController::class, 'login']);
