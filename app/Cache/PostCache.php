<?php

namespace App\Cache;

use App\Models\Post;
use Exception;
use Illuminate\Support\Facades\Cache;

class PostCache
{
    /**
     * Get a Post model by uuid and cache the model.
     * 
     * If Post not found, store the cache with value false (boolean),
     * this way we prevents DB from querying the non-exists post multiple times.
     */
    public function getPostByUuid(string $uuid): false|Post
    {
        $cacheDuration = config('custom.cache.post.ttl_duration');
        $cacheLockDuration = config('custom.cache.lock.lock_duration');
        $cacheLockRetryInterval = config('custom.cache.lock.retry_interval');

        $cacheKey = str_replace('*', $uuid, config('custom.cache.post.pattern'));

        $maxAttempts = config('custom.cache.lock.max_attempts');
        $attempt = 0;

        while ($attempt < $maxAttempts) {
            $attempt++;

            $post = Cache::get($cacheKey, null);

            if (isset($post)) {
                return $post;
            }

            $lock = Cache::lock(name: "lock:{$cacheKey}", seconds: $cacheLockDuration);

            if ($lock->get()) {
                try {
                    return Cache::remember($cacheKey, $cacheDuration, function () use ($uuid): false|Post {
                                $post = Post::withTrashed()->where('uuid', $uuid)->first();

                                return $post ?? false;
                            });
                } catch (Exception $e) {
                    report($e);

                    /**
                     * Something went wrong during cache process above, you either:
                     * 
                     * 1. Build a failure mode; by querying the post (again),
                     *      and let next requests cache it once the cache mechanism restored
                     * 2. Throw the exception (Or custom exception like 500 / 503)
                     * 
                     * Since I'm gonna keep this repo simple, I will throw the exception like below
                     */

                    throw $e;
                } finally {
                    $lock->release();
                }
            }

            // Wait before re-check $post cache again
            if ($attempt < $maxAttempts) {
                sleep($cacheLockRetryInterval);
            }
        }

        // Let user try again from client-side
        abort(500);
    }
}
