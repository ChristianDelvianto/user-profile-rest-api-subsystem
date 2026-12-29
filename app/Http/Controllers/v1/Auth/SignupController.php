<?php

namespace App\Http\Controllers\v1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\v1\Auth\SignupRequest;
use App\Models\User;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SignupController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(SignupRequest $request): JsonResponse
    {
        try {
            $user = DB::transaction(function () use ($request): User {
                        $user = User::create($request->validated());

                        $user->stats()->create();

                        return $user;
                    });

            /**
             * Do other stuffs after $user created
             * 
             * Example:
             * 1. Send email for email verification
             * 2. Initialize $user's cache
             * 3. Create $user's storage directory
             * 4. Report to internal analytic
             * 5. Get $user's geographic location and save it, for example:
             *      5a. Region-based or country-based content recommendations
             *      5b. Internal analytics and geographical usage insights (GUD)
             *      5c. Suggesting users to follow based on geographic proximity
             *      5d. Identifying and surfacing locally trending posts
             *      5e. Collect geographical analytics, including active users by region, user engagement, and regional growth trends
             * 6. Index $user for search (Elasticsearch / Meilisearch)
             * 7. Etc
             * 
             * You get the idea ;)
             */

            return response()->json(null, 204);
        } catch (Exception $e) {
            report($e);

            throw $e;
        }
    }
}
