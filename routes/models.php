<?php

use App\Cache\PostCache;
use App\Cache\UserCache;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Returning null causes Laravel to throw an exception immediately,
 * preventing the middleware and controller from executing.
 * 
 * Laravel's route model binding will automatically return a 404 response.
 */

Route::bind('post', function (string $value): ?Post {
    if (! Str::isUuid($value)) {
        return null;
    }

    $post = app(PostCache::class)->getPostByUuid($value);

    return $post === false ? null : $post;
});

Route::bind('user', function (string $value): ?User {
    $userUsernameMaxLength = config('custom.user.username.max_length');
    $userUsernameMinLength = config('custom.user.username.min_length');

    $userCache = app(UserCache::class);

    // The route param is ID
    if (preg_match('/^[0-9]+$/', $value)
        && intval($value) > 0 // Ensures no value like: 00, 01, 0001, 0002
    ) {
        $user = $userCache->getUserById($value);

        return $user === false ? null : $user;
    }


    /**
     * The route param is a username
     * 
     * Note:
     * If you worry about username case-insensitivity,
     * See migration: 2026_10_09_053113_change_user_username_to_citext.php
     */
    if (preg_match('/^[a-zA-Z0-9._]+$/', $value)
        && strlen($value) >= $userUsernameMinLength
        && strlen($value) <= $userUsernameMaxLength
    ) {
        $userId = $userCache->getUserIdByUsername($value);

        if ($userId === false) {
            return null;
        }

        $user = $userCache->getUserById($userId);

        return $user === false ? null : $user;
    }
    
    // Not integer nor match with username regex
    return null;
});
