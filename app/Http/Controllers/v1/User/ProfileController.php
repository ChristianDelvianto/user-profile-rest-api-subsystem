<?php

namespace App\Http\Controllers\v1\User;

use App\Http\Controllers\Controller;
use App\Http\Resources\v1\UserResource;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ProfileController extends Controller
{
    protected int $followersCount = 0;
    protected int $followingCount = 0;
    protected bool $isFollowed = false;

    /**
     * Handle the incoming request.
     * 
     * We intentionally do not show `posts_count` on user profiles, why? These are the reasons:
     * 1. Encourage users to spend more time exploring the app.
     * 2. Avoid making profiles with fewer posts look inactive.
     * 3. Prevent users from feeling pressured to post more just to increase their count.
     * 4. Encourage users to focus on sharing good content rather than posting more often.
     */
    public function __invoke(Request $request, User $user): JsonResponse
    {
        $userStats = UserStat::where('user_id', $user->id)
                    ->firstOr(function () {
                        // You can add a small script below to log this event for auditing purposes

                        /**
                         * Do not throw 404 error,
                         * returning 404 could mislead the user into thinking their account does not exist.
                         * 
                         * (You could use custom exception)
                         */
                        throw new HttpException(500);
                    });

        $followersCountCacheKey = str_replace('*', $user->id, config('custom.cache.user_stat.pattern.followers_count'));
        $followingCountCacheKey = str_replace('*', $user->id, config('custom.cache.user_stat.pattern.following_count'));

        $cache = Cache::many(keys: [$followersCountCacheKey, $followingCountCacheKey]);

        // Fallback to UserStat
        $this->followersCount = $cache[$followersCountCacheKey] ?? $userStats->followers_count;
        $this->followingCount = $cache[$followingCountCacheKey] ?? $userStats->following_count;

        if ($request->user() && $request->user()->id !== $user->id) {
            $this->isFollowed = $user->followers()
                                ->wherePivot('follower_id', $request->user()->id)
                                ->exists();
        }

        // Fallback when $request->user() is following $user but $followersCount has value 0
        if ($request->user() && $this->isFollowed && (int) $this->followersCount === 0) {
            $this->followersCount = 1;
        }

        return response()->json([
            'followers_count' => (int) $this->followersCount, // Convert to integer, the value could come from cache (string-based)
            'following_count' => (int) $this->followingCount, // Convert to integer, the value could come from cache (string-based)
            'is_followed' => $this->isFollowed,
            'profile' => UserResource::make($user)
        ]);
    }
}
