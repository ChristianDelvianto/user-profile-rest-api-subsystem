<?php

namespace App\Cache;

use App\Models\Post;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class PostStatCache
{
    public function setPostCountAttributes(Collection|Post $posts): void
    {
        $commentsCountCacheKeyPattern = config('custom.cache.post_stat.pattern.comments_count');
        $likesCountCacheKeyPattern = config('custom.cache.post_stat.pattern.likes_count');
        $viewsCountCacheKeyPattern = config('custom.cache.post_stat.pattern.views_count');

        /**
         * Single post
         */
        if ($posts instanceof Post) {
            $commentsCountCacheKey = str_replace('*', $posts->id, $commentsCountCacheKeyPattern);
            $likesCountCacheKey = str_replace('*', $posts->id, $likesCountCacheKeyPattern);
            $viewsCountCacheKey = str_replace('*', $posts->id, $viewsCountCacheKeyPattern);

            $cache = Cache::many(keys: [$commentsCountCacheKey, $likesCountCacheKey, $viewsCountCacheKey]);

            $posts->setAttribute(key: 'comments_count', value: intval($cache[$commentsCountCacheKey] ?? $posts->comments_count));
            $posts->setAttribute(key: 'likes_count', value: intval($cache[$likesCountCacheKey] ?? $posts->likes_count));
            $posts->setAttribute(key: 'views_count', value: intval($cache[$viewsCountCacheKey] ?? $posts->views_count));

            // Fallback when post is liked but $likesCount has value 0
            if ($posts->is_liked === true && $posts->likes_count === 0) {
                $posts->setAttribute(key: 'likes_count', value: 1);
            }

            return;
        }

        /**
         * Collection of posts
         */
        $cacheKeys = [];

        foreach ($posts->pluck('id') as $postId) {
            $commentsCountCacheKey = str_replace('*', $postId, $commentsCountCacheKeyPattern);
            $likesCountCacheKey = str_replace('*', $postId, $likesCountCacheKeyPattern);
            $viewsCountCacheKey = str_replace('*', $postId, $viewsCountCacheKeyPattern);

            array_push($cacheKeys, $commentsCountCacheKey, $likesCountCacheKey, $viewsCountCacheKey);
        }

        $cache = Cache::many(keys: array_unique($cacheKeys));

        foreach ($posts as $post) {
            $commentsCountCacheKey = str_replace('*', $post->id, $commentsCountCacheKeyPattern);
            $likesCountCacheKey = str_replace('*', $post->id, $likesCountCacheKeyPattern);
            $viewsCountCacheKey = str_replace('*', $post->id, $viewsCountCacheKeyPattern);

            $post->setAttribute(key: 'comments_count', value: intval($cache[$commentsCountCacheKey] ?? $post->comments_count));
            $post->setAttribute(key: 'likes_count', value: intval($cache[$likesCountCacheKey] ?? $post->likes_count));
            $post->setAttribute(key: 'views_count', value: intval($cache[$viewsCountCacheKey] ?? $post->views_count));

            // Fallback when post is liked but $likesCount has value 0
            if ($post->is_liked === true && $post->likes_count === 0) {
                $post->setAttribute(key: 'likes_count', value: 1);
            }
        }
    }
}
