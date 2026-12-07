<?php

return [
    'body' => [
        /**
         * Determine the maximum number of characters allowed in a post's body
         */
        'max_length' => 500
    ],

    'gallery' => [
        /**
         * Determine how long post's images and videos still can be accessed after the post is deleted (soft deleted),
         * Set the value below to 0, if you are not allowing users to access deleted post images and videos.
         */
        'access_duration_after_soft_deleted' => 60, // In minutes

        /**
         * Determine the maximum number of media items allowed in a post's gallery
         */
        'max_length' => 10,

        'image' => [
            /**
             * Maximum image file size in KB (2048 = 2 MB).
             * This limit supports high-quality image uploads.
             *
             * Since we are not developing the post upload API,
             * this setting is commented out for now.
             */
            // 'bytes_size' => 2048,

            'extensions' => ['jpeg', 'jpg', 'png', 'webp'],

            /**
             * Minimum image height in pixels
             */
            // 'min_height_dimension' => 400,

            /**
             * Minimum image width in pixels
             */
            // 'min_width_dimension' => 400,
        ],

        'video' => [
            /**
             * Maximum video file size in KB (51200 = 50 MB)
             * This limit supports high-quality video uploads
             *
             * Since we are not developing the post upload API,
             * this setting is commented out for now
             */
            // 'bytes_size' => 51200,

            'extensions' => ['avi', 'mp4', 'webm'],

            /**
             * Minimum video height in pixels
             */
            // 'min_height_dimension' => 400,

            /**
             * Minimum video duration in seconds
             */
            'min_duration_length' => 5,

            /**
             * Minimum video height dimension
             */
            // 'min_width_dimension' => 400

            /**
             * Maximum video duration in seconds
             */
            'max_duration_length' => 60,
        ]
    ]
];
