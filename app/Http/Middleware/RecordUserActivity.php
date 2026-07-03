<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordUserActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);
        $userId = $request->user()?->id;

        /** @var Response $response */
        $response = $next($request);

        if ($userId && ! $this->shouldSkip($request)) {
            app(ActivityLogService::class)->record(
                'page_activity',
                null,
                $this->description($request),
                [
                    'method' => $request->method(),
                    'route' => $request->route()?->getName(),
                    'path' => $request->path(),
                    'url' => $request->fullUrl(),
                    'status_code' => $response->getStatusCode(),
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                    'input' => $this->safeInput($request),
                ],
                $userId
            );
        }

        return $response;
    }

    private function shouldSkip(Request $request): bool
    {
        return $request->isMethod('HEAD')
            || $request->is('storage/*')
            || $request->is('admin/css/*')
            || $request->is('admin/js/*')
            || $request->is('admin/images/*')
            || $request->is('dataTables/*')
            || $request->is('favicon/*');
    }

    private function description(Request $request): string
    {
        $routeName = $request->route()?->getName();

        if ($routeName) {
            return 'Visited '.$routeName;
        }

        return $request->method().' '.$request->path();
    }

    /**
     * @return array<string, mixed>
     */
    private function safeInput(Request $request): array
    {
        $safeInput = [];

        $excluded = [
            'password',
            'password_confirmation',
            'current_password',
            '_token',
            '_method',
        ];

        foreach ($request->request->all() as $key => $value) {
            if (in_array((string) $key, $excluded, true)) {
                continue;
            }

            $safeInput[(string) $key] = is_string($value) && strlen($value) > 500
                ? substr($value, 0, 500)
                : $value;
        }

        return $safeInput;
    }
}
