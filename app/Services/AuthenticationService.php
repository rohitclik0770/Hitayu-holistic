<?php

namespace App\Services;

use App\Http\Requests\LoginRequest;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthenticationService
{
    public function authenticate(LoginRequest $login_request): void
    {
        $credentials = $login_request->credentials();
        $user = User::query()->where('email', $credentials['email'])->first();

        if ($user && $this->isLocked($user)) {
            $this->recordFailedAttempt($login_request, $user, 'Account is locked.');

            throw ValidationException::withMessages([
                'email' => 'This account is temporarily locked. Please try again later.',
            ]);
        }

        if ($user && ! $user->is_active) {
            $this->recordFailedAttempt($login_request, $user, 'Account is deactivated.');

            throw ValidationException::withMessages([
                'email' => 'This account has been deactivated. Please contact your administrator.',
            ]);
        }

        if (! Auth::attempt($credentials, $login_request->boolean('remember'))) {
            $this->recordFailedAttempt($login_request, $user, 'Invalid credentials.');

            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        $login_request->session()->regenerate();
        $authenticated_user = $login_request->user();

        if ($authenticated_user instanceof User) {
            $authenticated_user->forceFill([
                'failed_login_count' => 0,
                'locked_until' => null,
                'last_login_at' => now(),
            ])->save();

            $this->recordHistory($login_request, $authenticated_user, true);
            app(ActivityLogService::class)->record('login', $authenticated_user, 'User logged in.', [
                'email' => $authenticated_user->email,
                'ip' => $login_request->ip(),
                'user_agent' => $login_request->userAgent(),
                'remember' => $login_request->boolean('remember'),
            ], $authenticated_user->id);
        }
    }

    public function logout(Request $request): void
    {
        $user = $request->user();

        if ($user instanceof User) {
            LoginHistory::query()
                ->where('user_id', $user->id)
                ->whereNull('logged_out_at')
                ->latest('logged_in_at')
                ->limit(1)
                ->update(['logged_out_at' => now()]);

            app(ActivityLogService::class)->record('logout', $user, 'User logged out.', [
                'email' => $user->email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ], $user->id);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function isLocked(User $user): bool
    {
        return $user->locked_until instanceof Carbon && $user->locked_until->isFuture();
    }

    private function recordFailedAttempt(LoginRequest $login_request, ?User $user, string $reason): void
    {
        if ($user) {
            $failed_login_count = ((int) $user->failed_login_count) + 1;

            $user->forceFill([
                'failed_login_count' => $failed_login_count,
                'locked_until' => $failed_login_count >= 5 ? now()->addMinutes(15) : $user->locked_until,
            ])->save();
        }

        $this->recordHistory($login_request, $user, false, $reason);

        app(ActivityLogService::class)->record('login_failed', $user, 'Failed login attempt.', [
            'email' => $login_request->input('email'),
            'ip' => $login_request->ip(),
            'user_agent' => $login_request->userAgent(),
            'reason' => $reason,
        ], $user?->id);
    }

    private function recordHistory(Request $request, ?User $user, bool $successful, ?string $failure_reason = null): void
    {
        LoginHistory::create([
            'user_id' => $user?->id,
            'email' => $request->input('email'),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'successful' => $successful,
            'failure_reason' => $failure_reason,
            'logged_in_at' => now(),
        ]);
    }
}
