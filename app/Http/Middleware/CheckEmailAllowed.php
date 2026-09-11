<?php

namespace BookStack\Http\Middleware;

use BookStack\Access\EmailAllowlist;
use BookStack\Exceptions\ApiAuthException;
use Closure;
use Illuminate\Http\Request;

/**
 * Check that the current user's email address is permitted by the
 * AUTH_EMAIL_ALLOWLIST option, logging them out if not.
 *
 * Runs on every request, rather than just at login, so that sessions,
 * remember-me cookies and API tokens issued before an address was removed
 * from the allowlist stop working immediately.
 */
class CheckEmailAllowed
{
    public function __construct(
        protected EmailAllowlist $allowlist
    ) {
    }

    /**
     * Handle an incoming request.
     *
     * @throws ApiAuthException
     */
    public function handle(Request $request, Closure $next)
    {
        if (!auth()->check() || $this->allowlist->allows(auth()->user()->email)) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            throw new ApiAuthException(trans('auth.email_not_allowed'), 403);
        }

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->ajax()) {
            return response('Unauthorized.', 401);
        }

        session()->flash('error', trans('auth.email_not_allowed'));

        return redirect()->to('/login');
    }
}
