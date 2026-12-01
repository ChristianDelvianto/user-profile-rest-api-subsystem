<?php

use App\Http\Controllers\v1\Post\LikeController;
use App\Http\Controllers\v1\Post\UnlikeController;
use Illuminate\Support\Facades\Route;

Route::prefix('post')
->as('post.')
->group(function () {
    Route::prefix('{post}') // Route key name is 'uuid', see Post model for more detail
    ->group(function () {
        // You can put other routes here

        Route::prefix('like')
        ->middleware(['auth:web'])
        ->group(function () {
            Route::post('/', LikeController::class)->withTrashed()->name('like');
            Route::delete('/', UnlikeController::class)->withTrashed()->name('unlike');
        });
    });
});
