<?php

use App\Cache\PostCache;
use App\Models\Post;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Returning null causes Laravel to throw an exception immediately,
 * preventing the middleware and controller from executing.
 */
Route::bind('post', function (string $value): ?Post {
    if (! Str::isUuid($value)) return null;

    $post = app(PostCache::class)->getByUuid($value);

    /**
     * Return null if $post is false (not found).
     * Laravel's route model binding will automatically return a 404 response.
     */
    return $post === false ? null : $post;
});
