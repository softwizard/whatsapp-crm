<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user->workspace_id) {
            return $user->is_super_admin ? redirect()->route('admin.workspaces.index') : abort(403);
        }
        if (! $user->workspace->isActive()) {
            Auth::logout();

            return redirect()->route('login')->withErrors(['email' => 'This workspace is suspended. Contact support.']);
        }

        return $next($request);
    }
}
