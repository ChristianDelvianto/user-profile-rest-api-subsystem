<?php

return [
    /**
     * For route model binding, see:
     * 1. App\Cache\PostCache.php
     * 2. App\Cache\UserCache.php
     * 
     * Note:
     * Considering most common HTTP timeout (60 seconds),
     * the calculation for 'max_attempts' and 'retry_interval' must be below 60 seconds
     */
    'lock' => [
        /**
         * How long the lock remains valid after being acquired, before it automatically expires.
         */
        'lock_duration' => 10, // In seconds

        /**
         * Maximum number of attempts to acquire the lock before giving up.
         */
        'max_attempts' => 5,

        /**
         * Number of seconds to wait between consecutive lock acquisition attempts.
         */
        'retry_interval' => 3, // In seconds
    ],
    'notification' => [
        /**
         * When a user trigger an action that put them into grouped notification,
         * instead of relying with DB to fetch the notification everytime, we use cache.
         * 
         * Example action type:
         * 1. User following other user
         * 2. User liking other users post
         * 
         * Example usage:
         * 1. CreateAccountFollowerTypeOrAttachNewUserJob
         * 2. CreatePostLikeTypeOrAttachNewUserJob
         */
        'last_group' => [
            'pattern' => [
                /** Replace * with user's id */
                'account_follower' => 'user:*:notification:account_follower',

                /** Replace * with post's id */
                'post_like' => 'post:*:notification:post_like'
            ]
        ],

        'ttl_duration' => (60 * 60) * 24, // In seconds

        'pattern' => [
            /** Replace * with notification's uuid */
            'groups_count' => 'notification:*:groups_count',
        ]
    ],

    'post' => [
        'ttl_duration' => (60 * 60) * 24, // In seconds

        'pattern' => 'post:*' // Replace * with post's uuid
    ],

    'post_stat' => [
        'ttl_duration' => (60 * 60) * 24, // In seconds

        'pattern' => [
            /** Replace * with post's id */
            'likes_count' => 'post_stat:*:likes_count',

            'comments_count' => 'post_stat:*:comments_count',

            'views_count' => 'post_stat:*:views_count'
        ]
    ],

    'user' => [
        'ttl_duration' => (60 * 60) * 24, // In seconds

        'pattern' => [
            /** Replace * with user's id */
            'id' => 'user:id:*',

            /** Replace * with user's username */
            'username' => 'user:username:*'
        ]
    ],

    'user_stat' => [
        'ttl_duration' => (60 * 60) * 24, // In seconds

        'pattern' => [ /** Replace * with user's id */
            'followers_count' => 'user_stat:*:followers_count',

            'following_count' => 'user_stat:*:following_count',

            'notifications_count' => 'user_stat:*:notifications_count',

            'last_read_notification_at' => 'user_stat:*:last_read_notification_at'
        ]
    ]
];
