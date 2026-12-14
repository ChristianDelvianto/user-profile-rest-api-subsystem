<?php

use App\Http\Controllers\Web\Assets\PostImageGalleryController;
use App\Http\Controllers\Web\Assets\PostVideoGalleryController;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('welcome');
// });

/**
 * Why are we putting these routes in web.php?
 *
 * So API routes can focus on data exchange, simple.
 */
Route::prefix('assets')
->as('assets.')
->group(function () {
    /**
     * The route parameter uses `uuid` as its key.
     * (See the Post model for its configuration)
     *
     * UUIDs are used instead of exposing internal database IDs in public URLs,
     * reducing the risk of predictable ID enumeration and unauthorized record discovery.
     */
    Route::prefix('post/{post}')
    ->as('post.')
    ->group(function () {
        Route::get('image/{file_name}', PostImageGalleryController::class)->name('image');

        Route::get('video/{file_name}', PostVideoGalleryController::class)->name('video');
    });
});
