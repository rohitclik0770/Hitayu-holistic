<?php

namespace App\Http\Middleware;

use App\Models\TenantDomain;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IdentifyTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(TenantContext::class);
        $context->clear();

        if ($request->user()?->tenant) {
            $context->set($request->user()->tenant);
        } else {
            $domain = TenantDomain::query()
                ->with('tenant')
                ->where('domain', $request->getHost())
                ->first();

            if ($domain?->tenant?->is_active) {
                $context->set($domain->tenant);
            }
        }

        /** @var Response $response */
        $response = $next($request);

        $context->clear();

        return $response;
    }
}
