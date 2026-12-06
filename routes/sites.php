<?php

use App\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;

// Somente hosts {subdominio}.{dominio dos sites}. O host do painel nunca e tratado como site.
Route::domain('{subdomain}.'.config('leadforge.sites.domain'))
    ->where(['subdomain' => '[a-z0-9-]+'])
    ->group(function () {
        Route::get('/', [PublicSiteController::class, 'show']);
        Route::get('/robots.txt', [PublicSiteController::class, 'robots']);
        Route::get('/descadastrar', [PublicSiteController::class, 'optOutForm']);
        Route::post('/descadastrar', [PublicSiteController::class, 'optOut'])->middleware('throttle:site-optout');
    });
