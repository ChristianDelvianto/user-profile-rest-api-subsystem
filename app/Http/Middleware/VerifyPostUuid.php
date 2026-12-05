<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class VerifyPostUuid
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $postUuid = $request->route('postUuid', null);

        abort_if(is_null($postUuid) || ! Str::isUuid($postUuid), 404);

        return $next($request);
    }
}
