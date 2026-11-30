<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): SymfonyResponse
    {
        $user = $request->user();

        if (! $user) {
            return Response::error('Authentication is required.', 401);
        }

        if (! \in_array($user->role, $roles, true)) {
            return Response::error('You are not authorized to perform this action.', 403);
        }

        return $next($request);
    }
}
