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
     * The $post variable below contains a cached post and is guaranteed
     * to be a valid Post record (see routes/models.php, line 29).
     *
     * Why use cache?
     * Let's say a single post containing 10 images appears in the feeds
     * of 10,000 users, and each user wants to view all 10 images.
     * The resulting number of database queries would be:
     *
     * 10,000 users * 10 images = 100,000 database queries.
     *
     * Now, let's consider a scenario where 10,000 users view a full feed
     * containing 20 posts per page, with each post containing 10 images
     * (assuming all posts have 10 images).
     *
     * The resulting number of database queries would be:
     *
     * 10,000 users * 20 posts * 10 images = 2,000,000 database queries.
     *
     * Therefore, we use caching to reduce the load on the database.
     */
    public function __invoke(Request $request, Post $post, string $file_name): BinaryFileResponse
    {
        $postGalleryAccessDurationAfterSoftDeleted = config('custom.post.gallery.access_after_soft_deleted');

        /**
         * Abort and return 404 if:
         * 1. $file_name is not a valid file name
         * 2. Post disk value is not 'local'
         * 3. Post is soft deleted and the difference between 'now' and deleted_at is greater than 1 hour
         * 
         * Note:
         * Users still can access the images within 60 minutes (1 hour) after the post is soft deleted.
         * why I'm allowing this? So there will be no broken images / videos on clients end,
         * as it could affect their user experiences. (You can set the param from config/custom/post.php)
         */
        abort_if(
            ! preg_match('/^[a-zA-Z0-9_-]+\.(jpeg|jpg|png|webp)$/', $file_name)
            || $post->disk !== PostDisk::Local->value
            || $post->trashed() && Carbon::parse($post->deleted_at)->diffInHours(now(), true) > $postGalleryAccessDurationAfterSoftDeleted
        , 404);

        $galleries = collect($post->gallery); // $post->gallery is an array

        // Search the $file_name in the post's gallery, if not found, abort and return 404
        $gallery = $galleries->where('type', 'image')->where('file_name', $file_name)->firstOrFail();

        /**
         * We use 'local' disk for this repo, and we already check if the post's disk is 'local' above,
         * so we can safely use 'local' disk below
         */
        $storageDisk = Storage::disk(PostDisk::Local->value);

        // Check if file exists within the storage
        abort_if(! $storageDisk->exists("posts/{$post->uuid}/{$file_name}"), 404);

        return response()->file($storageDisk->path("posts/{$post->uuid}/{$file_name}"), [
            'Cache-Control' => 'no-store, no-cache, private, must-revalidate',
            'Content-Type' => $gallery['mime_type'],
            'Content-Disposition' => "inline; filename=\"{$file_name}\"",
            'X-Accel-Buffering' => 'no', // For Nginx/FastCGI to prevent proxy buffering
            'X-Content-Type-Options' => 'nosniff'
        ]);
    }
}
