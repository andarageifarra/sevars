<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActive
{
    /**
     * Reject suspended / pending / rejected accounts on every request.
     * Token revocation happens in UserController, this is defense-in-depth
     * so a token issued before suspension cannot keep working.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            return response()->json([
                'message' => 'Account is not active.',
                'data' => ['status' => $user->status],
            ], 403);
        }

        return $next($request);
    }
}
