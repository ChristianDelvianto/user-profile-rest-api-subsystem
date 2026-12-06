<?php

namespace App\Cache;

use App\Models\Post;
use Illuminate\Support\Facades\Cache;

class PostCache
{
    /**
     * Get a Post model and cache it.
     * 
     * If Post not found, store the cache with value false (boolean),
     * this way we prevents DB from querying the non-exists post multiple times.
     */
    public function getByUuid(string $uuid): false|Post
    {
        $cacheDuration = config('custom.cache.post.ttl_duration');

        $cacheKey = str_replace('*', $uuid, config('custom.cache.post.pattern'));

        return Cache::remember($cacheKey, $cacheDuration, function () use ($uuid): false|Post {
                    /**
                     * We are returning false if post not exists.
                     * 
                     * We will cache non-exists post with value false,
                     * this way we prevents DB from querying the non-exists post multiple times.
                     */
                    $post = Post::withTrashed()
                            ->where(column: 'uuid', operator: '=', value: $uuid)
                            ->first();

                    return $post ?? false;
                });
    }
}
