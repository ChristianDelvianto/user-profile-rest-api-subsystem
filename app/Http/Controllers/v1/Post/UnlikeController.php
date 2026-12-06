<?php

namespace App\Http\Controllers\v1\Post;

use App\Http\Controllers\Controller;
use App\Jobs\Notification\Post\PostLikeTypeDetachUserJob;
use App\Jobs\PostStat\UpdateLikesCountCacheJob;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnlikeController extends Controller
{
    /**
     * Handle the incoming request.
     * 
     * Note:
     * $post below is a cached Post and the value is guaranteed Post record, (See routes/models.php: line 11)
     */
    public function __invoke(Request $request, Post $post): JsonResponse
    {
        // Please read LikeController.php for explanation why we returning successful response when post deleted
        if ($post->trashed()) {
            return response()->json(null, 204);
        }

        if (1 === $post->likes()->detachOrFail($request->user()->id)) {
            UpdateLikesCountCacheJob::dispatch(post: $post, count: -1)->onQueue('high');

            // Only dispatch when $request->user() does not own the $post
            PostLikeTypeDetachUserJob::dispatchIf(
                                        boolean: $request->user()->id !== $post->user_id,
                                        user: $request->user(),
                                        post: $post
                                    )
                                    ->onQueue('high');
        }

        return response()->json(null, 204);
    }
}
