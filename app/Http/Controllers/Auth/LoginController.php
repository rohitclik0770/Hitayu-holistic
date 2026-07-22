<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\AuthenticationService;
use App\Support\PermissionRegistrar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->to($this->landingUrlForUser(Auth::user()));
        }

        return view('auth.login');
    }

    public function authenticate(LoginRequest $login_request, AuthenticationService $authentication_service): RedirectResponse
    {
        $authentication_service->authenticate($login_request);
        $user = $login_request->user();
        $defaultUrl = $this->landingUrlForUser($user);
        $intendedUrl = $login_request->session()->pull('url.intended');

        return redirect()->to($this->safeRedirectUrl($intendedUrl, $defaultUrl, $user));
    }

    public function logout(Request $request, AuthenticationService $authentication_service): RedirectResponse
    {
        $authentication_service->logout($request);

        return redirect()->route('login');
    }

    private function landingUrlForUser(?User $user): string
    {
        $dashboardSections = [
            'ecommerce' => [
                'url' => route('ivr.dashboard'),
                'permissions' => ['dashboard.ivr'],
            ],
            'support' => [
                'url' => route('support.index'),
                'permissions' => ['dashboard.support'],
            ],
            'orders' => [
                'url' => route('shopify.dashboard'),
                'permissions' => ['dashboard.shopify'],
            ],
            'shiprocket' => [
                'url' => route('erp.shiprocket.segment', 'overview'),
                'permissions' => ['dashboard.shiprocket'],
            ],
            'inventory' => [
                'url' => route('erp.inventory.index', 'dashboard'),
                'permissions' => ['dashboard.inventory'],
            ],
        ];

        $permissionPages = [
            ['url' => route('support.segment', 'all'), 'permissions' => ['support.view']],
            ['url' => route('ecommerce.calling-queue'), 'permissions' => ['leads.ivr.view', 'leads.view']],
            ['url' => route('sales.confirmed-orders'), 'permissions' => ['orders.view']],
            ['url' => route('erp.shiprocket.segment', 'processing'), 'permissions' => ['shipments.view']],
            ['url' => route('erp.inventory.index', 'current-stock'), 'permissions' => ['inventory.current_stock', 'inventory.stock_ledger', 'orders.view']],
            ['url' => route('attendance'), 'permissions' => ['employee.attendance']],
            ['url' => route('notifications.index'), 'permissions' => ['notifications.view']],
            ['url' => route('settings.integrations'), 'permissions' => ['settings.integrations.view', 'settings.integrations']],
            ['url' => route('customers'), 'permissions' => ['customers.view']],
            ['url' => route('products'), 'permissions' => ['products.view']],
            ['url' => route('erp.payments'), 'permissions' => ['payments.view']],
            ['url' => route('erp.packing'), 'permissions' => ['packing.view']],
            ['url' => route('erp.reports'), 'permissions' => ['reports.view']],
            ['url' => route('erp.logs'), 'permissions' => ['logs.view']],
            ['url' => route('erp.rbac.index'), 'permissions' => ['users.view', 'roles.view', 'permissions.view']],
        ];

        if ($user instanceof User) {
            $activeSection = $user->active_section;

            if (isset($dashboardSections[$activeSection]) && $this->userCanAccessSection($user, $dashboardSections[$activeSection]['permissions'])) {
                return $dashboardSections[$activeSection]['url'];
            }

            foreach (['ecommerce', 'support', 'orders', 'shiprocket', 'inventory'] as $section) {
                if ($this->userCanAccessSection($user, $dashboardSections[$section]['permissions'])) {
                    return $dashboardSections[$section]['url'];
                }
            }

            foreach ($permissionPages as $page) {
                if ($this->userCanAccessSection($user, $page['permissions'])) {
                    return $page['url'];
                }
            }
        }

        return route('ivr.dashboard');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userCanAccessSection(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (PermissionRegistrar::userCan($permission, $user)) {
                return true;
            }
        }

        return false;
    }

    private function safeRedirectUrl(?string $intendedUrl, string $defaultUrl, ?User $user): string
    {
        if (! $intendedUrl || ! $user instanceof User) {
            return $defaultUrl;
        }

        $path = '/'.ltrim((string) parse_url($intendedUrl, PHP_URL_PATH), '/');

        return match (true) {
            $path === '/support' && $this->userCanAccessSection($user, ['dashboard.support']) => $intendedUrl,
            str_starts_with($path, '/support/segment') && $this->userCanAccessSection($user, ['dashboard.support', 'support.view']) => $intendedUrl,
            $path === '/ivr-dashboard' && $this->userCanAccessSection($user, ['dashboard.ivr']) => $intendedUrl,
            $path === '/shopify-dashboard' && $this->userCanAccessSection($user, ['dashboard.shopify']) => $intendedUrl,
            str_starts_with($path, '/admin/shiprocket/overview') && $this->userCanAccessSection($user, ['dashboard.shiprocket']) => $intendedUrl,
            str_starts_with($path, '/admin/shiprocket') && $this->userCanAccessSection($user, ['shipments.view']) => $intendedUrl,
            str_starts_with($path, '/admin/inventory/dashboard') && $this->userCanAccessSection($user, ['dashboard.inventory']) => $intendedUrl,
            str_starts_with($path, '/admin/inventory') && $this->userCanAccessSection($user, ['inventory.current_stock', 'inventory.stock_ledger', 'orders.view']) => $intendedUrl,
            str_starts_with($path, '/sales') && $this->userCanAccessSection($user, ['orders.view']) => $intendedUrl,
            $path === '/attendance' && $this->userCanAccessSection($user, ['employee.attendance']) => $intendedUrl,
            $path === '/notifications' && $this->userCanAccessSection($user, ['notifications.view']) => $intendedUrl,
            $path === '/settings/integrations' && $this->userCanAccessSection($user, ['settings.integrations.view', 'settings.integrations']) => $intendedUrl,
            default => $defaultUrl,
        };
    }
}
