<?php

return [
    'body' => [
        'max_length' => 500
    ],

    'gallery' => [
        'max_length' => 10, // Determine how many media gallery for a post

        'image' => [ // You can set post gallery rules for images here
            /**
             * Max 1 image file size in KB; 2048 = 2 MB (To support high quality image upload)
             * 
             * Since we are not developing post upload API, I'm gonna comment it
             */
            // 'bytes_size' => 2048,

            'extensions' => ['jpeg', 'jpg', 'png', 'webp'],
        ],

        'video' => [ // You can set post gallery rules for videos here
            /**
             * Max 1 video file size in KB; 51200 = 50 MB (We can support high quality video upload)
             * 
             * Since we are not developing post upload API, I'm gonna comment it
             */
            // 'bytes_size' => 51200,

            'extensions' => ['avi', 'mp4', 'webm'],

            // 'min_height_dimension' => 400 // Min video height dimension

            'min_duration_length' => 5, // Min video duration in seconds

            // 'min_width_dimension' => 400 // Min video height dimension

            'max_duration_length' => 60, // Max video duration in seconds
        ]
    ]
];
