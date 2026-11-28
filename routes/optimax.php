<?php

use Devlixar\Optimax\Http\SitemapController;
use Illuminate\Support\Facades\Route;

Route::prefix(config('optimax.routes.prefix', 'optimax'))
    ->middleware(config('optimax.routes.middleware', ['web', 'auth']))
    ->group(function () {
        Route::get('/status', [SitemapController::class, 'status'])->name('optimax.status');
        Route::post('/generate', [SitemapController::class, 'generate'])->middleware('throttle:6,1')->name('optimax.generate');
    });
