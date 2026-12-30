<?php

namespace App\Http\Controllers\v1\User;

use App\Cache\PostStatCache;
use App\Http\Controllers\Controller;
use App\Http\Resources\v1\PostResource;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PostsController extends Controller
{
    /**
     * Handle the incoming request.
     * 
     * Note:
     * $user below is a cached user. (See `routes/models.php`)
     */
    public function __invoke(Request $request, User $user): JsonResponse
    {
        $pagination = Post::query()
                    ->select(
                        'posts.*',
                        'post_stats.comments_count',
                        'post_stats.likes_count',
                        'post_stats.views_count'
                    )
                    ->leftJoin('post_stats', 'posts.id', '=', 'post_stats.post_id')
                    ->when($request->user(), function (Builder $query) use ($request) {
                        $query->addSelect(
                                DB::raw('CAST(post_like.post_id IS NOT NULL AS BOOLEAN) AS is_liked')
                            )
                            ->leftJoin('post_like', function ($join) use ($request) {
                                $join->on('posts.id', '=', 'post_like.post_id')
                                    ->where('post_like.user_id', '=', $request->user()->id);
                            });
                    })
                    ->where('posts.user_id', $user->id)
                    ->orderBy('posts.created_at', 'DESC')
                    ->orderBy('posts.id', 'DESC')
                    ->cursorPaginate(20);

        if ($pagination->isNotEmpty()) {
            app(PostStatCache::class)->setPostCountAttributes(posts: $pagination->getCollection());
        }

        return response()->json([
            'has_more' => $pagination->hasMorePages(),
            'cursor' => optional($pagination->nextCursor())?->encode(),
            'items' => PostResource::collection($pagination->getCollection())
        ]);
    }
}
