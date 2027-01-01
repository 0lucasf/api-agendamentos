<?php

use App\Http\Controllers\Api\AgendamentoController;
use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:20,1')->group(function () {
    Route::post('/cadastro', [AuthController::class, 'cadastro']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    // Renovar emite credencial nova: mesmo limite de cadastro/login.
    Route::post('/token/renovar', [AuthController::class, 'renovarToken'])
        ->middleware('throttle:20,1');
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::apiResource('agendamentos', AgendamentoController::class);
});
