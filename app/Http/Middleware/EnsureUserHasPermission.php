<?php

namespace App\Http\Middleware;

use App\Support\PermissionRegistrar;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        abort_unless(PermissionRegistrar::userCan($permissions, $request->user()), 403);

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
