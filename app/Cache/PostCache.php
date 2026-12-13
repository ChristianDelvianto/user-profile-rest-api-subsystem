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
        $cacheDuration = config('custom.cache.post.ttl_duration');

        $cacheKey = str_replace('*', $uuid, config('custom.cache.post.pattern'));

        $maxAttempts = 15;
        $attempt = 0;

        while ($attempt < $maxAttempts) {
            $attempt++;

            $post = Cache::get($cacheKey, null);

            if (isset($post)) {
                return $post;
            }

            $lock = Cache::lock("lock:{$cacheKey}", 10);

            if ($lock->get()) {
                try {
                    return Cache::remember($cacheKey, $cacheDuration, function () use ($uuid): false|Post {
                                $post = Post::withTrashed()->where('uuid', $uuid)->first();

                                logger('[Process ' . getmypid() . '] created post cache');

                                return $post ?? false;
                            });
                } catch (Exception $e) {
                    throw $e;
                } finally {
                    $lock->release();
                }
            }

            if ($attempt < $maxAttempts) {
                usleep(random_int(1_000_000, 2_000_000));
            }
        }

        throw new \RuntimeException("Unable to retrieve post from cache after {$maxAttempts} attempts.");
    }
}
