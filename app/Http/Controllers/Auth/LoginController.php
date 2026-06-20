<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\AuthenticationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function authenticate(LoginRequest $login_request, AuthenticationService $authentication_service): RedirectResponse
    {
        $authentication_service->authenticate($login_request);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request, AuthenticationService $authentication_service): RedirectResponse
    {
        $authentication_service->logout($request);

        return redirect()->route('login');
    }
}
