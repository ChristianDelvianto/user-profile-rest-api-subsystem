<?php

use App\Http\Controllers\v1\Post\LikeController;
use App\Http\Controllers\v1\Post\UnlikeController;
use Illuminate\Support\Facades\Route;

Route::prefix('post')
->as('post.')
->group(function () {
    /**
     * The route parameter uses `uuid` as its key.
     * (See the Post model for its configuration)
     *
     * UUIDs are used instead of exposing internal database IDs in public URLs,
     * reducing the risk of predictable ID enumeration and unauthorized record discovery.
     */
    Route::prefix('{post}')
    ->group(function () {
        // You can put other routes here

        Route::prefix('like')
        ->middleware(['auth:web'])
        ->group(function () {
            Route::post('/', LikeController::class)->name('like');

            Route::delete('/', UnlikeController::class)->name('unlike');
        });
    });
});
