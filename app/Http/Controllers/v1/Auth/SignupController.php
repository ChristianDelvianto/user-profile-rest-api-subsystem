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
             * 2. Create $user's cache
             * 3. Create $user's storage directory
             * 4. Create internal analytic report
             * 5. Get user's location and store to internal analytic
             * 6. Index the user for search (Elasticsearch / Meilisearch)
             * 7. Etc
             */

            return response()->json(null, 204);
        } catch (Exception $e) {
            report($e);

            throw $e;
        }
    }
}
