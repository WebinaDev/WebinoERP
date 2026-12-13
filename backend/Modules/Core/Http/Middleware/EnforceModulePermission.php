<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves required Spatie permission from config/module_permissions.php
 * using module slug + first URI segment + HTTP method (view vs manage).
 *
 * Fail-closed: missing map / missing segment rules ⇒ 403 (not allow).
 *
 * Optional second parameter is the URI prefix slug when it differs from the
 * config key, e.g. module.permission:platform,site-builder (site-builder API
 * gated by the platform module).
 */
class EnforceModulePermission
{
    public function handle(Request $request, Closure $next, string $module, ?string $uriSlug = null): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => __('api.authentication_required'),
                'errors' => ['code' => 'UNAUTHORIZED'],
            ], 401);
        }

        if ($this->isSystemManager($user)) {
            return $next($request);
        }

        // Customer-portal users (role "client") may READ projects-module data:
        // every projects controller already narrows queries to the CRM accounts
        // linked to the portal user (App\Support\CustomerAccess). Writes stay
        // permission-gated so portal logins cannot manage staff-only records.
        if (
            $module === 'projects'
            && in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && $this->isPortalCustomer($user)
        ) {
            return $next($request);
        }

        $permission = $this->resolvePermission($module, $request, $uriSlug);

        if ($permission === null) {
            if (app()->environment('local')) {
                Log::warning('module.permission.unmapped', [
                    'module' => $module,
                    'path' => $request->path(),
                    'method' => $request->method(),
                ]);
            }

            return response()->json([
                'message' => __('api.permission_denied'),
                'errors' => [
                    'code' => 'FORBIDDEN',
                    'permission' => null,
                    'reason' => 'unmapped',
                ],
            ], 403);
        }

        if (! $this->userCan($user, $permission)) {
            return response()->json([
                'message' => __('api.permission_denied'),
                'errors' => [
                    'code' => 'FORBIDDEN',
                    'permission' => $permission,
                ],
            ], 403);
        }

        return $next($request);
    }

    /**
     * Portal customer = client role without any staff role (same rule the
     * projects/CRM controllers use for row-level scoping).
     */
    private function isPortalCustomer(mixed $user): bool
    {
        try {
            if (! method_exists($user, 'hasRole') || ! $user->hasRole('client')) {
                return false;
            }

            foreach (\App\Support\CustomerAccess::STAFF_ROLES as $role) {
                if ($user->hasRole($role)) {
                    return false;
                }
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function isSystemManager(mixed $user): bool
    {
        try {
            if (method_exists($user, 'hasRole') && $user->hasRole('system_manager')) {
                return true;
            }
        } catch (\Throwable) {
            // Role may be missing from the catalog after a partial seed.
        }

        return (string) ($user->dashboard_role ?? '') === 'system_manager';
    }

    private function userCan(mixed $user, string $permission): bool
    {
        try {
            return (bool) $user->can($permission);
        } catch (\Throwable) {
            return false;
        }
    }

    private function resolvePermission(string $module, Request $request, ?string $uriSlug): ?string
    {
        $map = config("module_permissions.{$module}", []);
        if ($map === []) {
            return null;
        }

        $path = trim($request->path(), '/');
        $slug = $uriSlug ?: str_replace('_', '-', $module);
        $prefix = "api/v1/{$slug}/";

        // Prefer the route group's real prefix when available.
        $routePrefix = trim((string) ($request->route()?->getPrefix() ?? ''), '/');
        if ($routePrefix !== '' && str_starts_with($path, $routePrefix.'/')) {
            $relative = substr($path, strlen($routePrefix) + 1);
        } elseif (str_starts_with($path, $prefix)) {
            $relative = substr($path, strlen($prefix));
        } elseif ($path === rtrim($prefix, '/')) {
            $relative = '';
        } else {
            $relative = $path;
        }

        $segment = explode('/', $relative)[0] ?: '*';
        // Employee portal lives under /hrm/me/*; do not re-map the next segment
        // (objectives, timesheets, …) onto admin permissions.
        if ($module === 'hrm' && (preg_match('#/hrm/me(/|$)#', $path) === 1)) {
            $segment = 'me';
        }
        // Self-service profile under /core/users/me/* belongs to the person, not to user admins.
        if ($module === 'core' && preg_match('#^users/me(/|$)#', $relative) === 1 && isset($map['me'])) {
            $segment = 'me';
        }
        $rules = $map[$segment] ?? $map['*'] ?? null;

        if (! is_array($rules)) {
            return null;
        }

        $isRead = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);

        // Collection POST (e.g. POST /provisions) may use a dedicated "create" permission.
        $parts = array_values(array_filter(explode('/', $relative), static fn ($p) => $p !== ''));
        if (
            ! $isRead
            && $request->method() === 'POST'
            && count($parts) === 1
            && isset($rules['create'])
            && is_string($rules['create'])
            && $rules['create'] !== ''
        ) {
            return $rules['create'];
        }

        $permission = $isRead ? ($rules['view'] ?? null) : ($rules['manage'] ?? $rules['view'] ?? null);

        return is_string($permission) && $permission !== '' ? $permission : null;
    }
}
