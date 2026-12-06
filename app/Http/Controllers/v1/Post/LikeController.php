<?php

namespace App\Http\Controllers\v1\Post;

use App\Http\Controllers\Controller;
use App\Jobs\Notification\Post\CreatePostLikeTypeOrAttachNewUserJob;
use App\Jobs\PostStat\UpdateLikesCountCacheJob;
use App\Models\Post;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LikeController extends Controller
{
    /**
     * Handle the incoming request.
     * 
     * Note:
     * $post below is a cached post and the value is guaranteed Post record,
     * For more detail of why we are using cache, see:
     * 1. routes/models.php: line 29
     * 2. PostImageGalleryController.php comments
     */
    public function __invoke(Request $request, Post $post): JsonResponse
    {
        /*
         * Note:
         * $post below is a cached post and the value is guaranteed Post record (See AppServiceProvider.php line 29)
         * 
         * Why we returning successful repsonse when post deleted?
         * 1. To keep frontend simple, no additional script needed to catch 404 error when liking deleted post. (In future we might need to re-evaluate this)
         * 2. To preserve user's experience, imagine a user liked 20 post during a single login session,
         *      and 12 of them are deleted post, if we return 404 error for those 12 posts, the user will encounter 404 error 12 times,
         *      and that would be a bad experience for the user.
         * 
         * Then, in what case we return 404 error?
         * 
         * 1. Post not found, permanent deleted by admin, or system (Cron / Scheduler)
         * 2. When user trying to fetch the post's detail by visiting the post's detail page, then we should return 404 because the post is deleted
         * 3. When user fetching comments of the post, then we should return 404 because the post is deleted
         */
        if ($post->trashed()) {
            return response()->json(null, 204);
        }

        try {
            // If $request->user() already like the $post, this line below will throw unique violation
            $post->likes()->attachOrFail($request->user()->id);

            UpdateLikesCountCacheJob::dispatch(post: $post, count: 1)->onQueue('high');

            // Only dispatch when $request->user() does not own the $post
            CreatePostLikeTypeOrAttachNewUserJob::dispatchIf(
                                                    boolean: $request->user()->id !== $post->user_id,
                                                    user: $request->user(),
                                                    post: $post
                                                )
                                                ->onQueue('high');

            return response()->json(null, 204);
        } catch (QueryException $e) {
            report($e);

            // $request->user() already liked the $post
            if ($e->getCode() === '23505' && str_contains($e->errorInfo[2] ?? '', 'post_like')) {
                return response()->json(null, 204);
            }

            throw $e;
        } catch (Exception $e) {
            report($e);

            throw $e;
        }
    }
}
