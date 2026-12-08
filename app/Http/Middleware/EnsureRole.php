<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage in routes:
 *   ->middleware('role:super_admin')
 *   ->middleware('role:super_admin,editor')
 *
 * Supported roles: super_admin, editor, viewer
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        // super_admin has full access to all protected staff/admin routes
        if ($user->role === 'super_admin') {
            return $next($request);
        }

        // admin has access to admin, editor, author, and viewer routes
        if ($user->role === 'admin' && (
            in_array('admin', $roles, true) ||
            in_array('editor', $roles, true) ||
            in_array('author', $roles, true) ||
            in_array('viewer', $roles, true)
        )) {
            return $next($request);
        }

        if (!in_array($user->role, $roles, true)) {
            abort(403, 'Insufficient permissions.');
        }

        return $next($request);
    }
}
