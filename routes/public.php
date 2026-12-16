<?php

use App\Http\Controllers\PublicShowcaseController;
use Illuminate\Support\Facades\Route;

// Apresentacao comercial rastreavel: link publico enviado ao cliente (sem login, sem cookies).
Route::prefix('apresentacao/{token}')->where(['token' => '[A-Za-z0-9]{32}'])->group(function () {
    Route::get('/', [PublicShowcaseController::class, 'show']);
    Route::get('/ir/{to}', [PublicShowcaseController::class, 'go'])->where(['to' => 'whatsapp|trial|demo']);
});
