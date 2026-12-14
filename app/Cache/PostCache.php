<?php

namespace App\Cache;

use App\Models\Post;
use Exception;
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
        $cacheKey = str_replace('*', $uuid, config('custom.cache.post.pattern'));

        $maxAttempts = config('custom.cache.lock.max_attempts');
        $attempt = 0;

        while ($attempt < $maxAttempts) {
            $attempt++;

            $post = Cache::get($cacheKey, null);

            if (isset($post)) {
                return $post;
            }

            $lock = Cache::lock(name: "lock:{$cacheKey}", seconds: config('custom.cache.lock.lock_duration'));

            if ($lock->get()) {
                try {
                    return Cache::remember($cacheKey, config('custom.cache.post.ttl_duration'), function () use ($uuid): false|Post {
                                $post = Post::withTrashed()->where('uuid', $uuid)->first();

                                return $post ?? false;
                            });
                } catch (Exception $e) {
                    throw $e;
                } finally {
                    $lock->release();
                }
            }

            // Wait before re-check $post cache again
            if ($attempt < $maxAttempts) {
                sleep(config('custom.cache.lock.retry_interval'));
            }
        }

        // Let user try again from client-side
        abort(500);
    }
}
