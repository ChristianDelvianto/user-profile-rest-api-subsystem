<?php

use App\Cache\PostCache;
use App\Models\Post;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * By returning null, Laravel would instantly throw exception,
 * so our middleware or controller will not run the script.
 */
Route::bind('post', function (string $uuid): ?Post {
    if (! Str::isUuid(value: $uuid, version: null)) return null;

    $post = app(abstract: PostCache::class)->getByUuid(uuid: $uuid);

    /**
     * return null if $post value is false (Not found),
     * route model binding will automatically throws 404 error.
     */
    return $post === false ? null : $post;
});
