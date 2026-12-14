<?php

namespace App\Http\Controllers\Web\Assets;

use App\Enums\PostDisk;
use App\Http\Controllers\Controller;
use App\Models\Post;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PostImageGalleryController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Note:
     * $post below is a cached post. (See `routes/models.php`)
     *
     * Why use cache?
     * Let's say a single post containing 10 images / videos appears in the feeds of 10,000 users,
     * and each user wants to view all 10 images / videos.
     * 
     * The resulting number of database queries would be:
     *
     * 10,000 users * 10 images / videos = 100,000 database queries.
     *
     * Now, let's consider a scenario where 10,000 users view one full feed pagination,
     * one pagination containing 20 posts per page, with each post containing 10 images / videos.
     * (Assuming all posts have 10 images / videos)
     *
     * The resulting number of database queries would be:
     *
     * 10,000 users * 20 posts * 10 images / videos = 2,000,000 database queries.
     * (2,000,000 freaking database queries, yep, you read it, just to check if a single post exists or not)
     *
     * (Ehem) pardon me, therefore, we use caching to reduce the load on the database.
     */
    public function __invoke(Request $request, Post $post, string $file_name): BinaryFileResponse
    {
        $postGalleryAccessDurationAfterSoftDeleted = config('custom.post.gallery.access_duration_after_soft_deleted');
        $postGalleryImageExtensions = implode(separator: '|', array: config('custom.post.gallery.image.extensions'));

        /**
         * Abort and return a 404 response if:
         * 1. $file_name is not a valid file name.
         * 2. The post's disk value is not 'local'.
         * 3. The post has been soft-deleted for more than 1 hour (Usually already out of algorithm scope / range).
         *
         * Note:
         * Users can still access images and videos for up to 60 minutes after a post has been soft-deleted.
         * (You can configure this duration in config/custom/post.php)
         *
         * Why allow this?
         * This helps prevent broken images and videos on the client side,
         * which could negatively affect the user experience.
         */
        abort_if(
            ! preg_match("/^[a-zA-Z0-9_-]+\.({$postGalleryImageExtensions})$/", $file_name)
            || $post->disk !== PostDisk::Local->value
            || $post->trashed() && Carbon::parse($post->deleted_at)->diffInMinutes(now(), true) > $postGalleryAccessDurationAfterSoftDeleted
        , 404);

        // $post->gallery is an array
        $galleries = collect($post->gallery);

        /**
         * Search the $file_name in the post's gallery, strict type check (image type)
         * 
         * If not found, abort and return 404
         */
        $gallery = $galleries->where('type', 'image')->where('file_name', $file_name)->first();

        abort_if(is_null($gallery), 404);

        $storage = Storage::disk(PostDisk::Local->value);
        $filePath = "posts/{$post->uuid}/{$file_name}"; // Assuming the parent directory will never change

        // Check if file exists within the storage
        abort_if(! $storage->exists($filePath), 404);

        return response()->file($storage->path($filePath), [
            'Cache-Control' => 'no-store, no-cache, private, must-revalidate',
            'Content-Type' => $gallery['mime_type'],
            'Content-Disposition' => "inline; filename=\"{$file_name}\"",
            'X-Accel-Buffering' => 'no', // For Nginx/FastCGI to prevent proxy buffering
            'X-Content-Type-Options' => 'nosniff'
        ]);
    }
}
