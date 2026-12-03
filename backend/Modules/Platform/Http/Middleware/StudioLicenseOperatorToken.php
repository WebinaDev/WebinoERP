<?php

namespace Modules\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Platform\Services\StudioLicense\StudioLicenseSecrets;
use Symfony\Component\HttpFoundation\Response;

/** Bearer operator token for the licence issuer. Fails closed when no token is configured. */
class StudioLicenseOperatorToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = app(StudioLicenseSecrets::class)->apiToken();
        if ($expected === null) {
            return response()->json(['message' => 'Licence issuer is not configured.'], 503)
                ->header('Cache-Control', 'no-store');
        }
        $given = (string) $request->bearerToken();
        if ($given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Unauthenticated.'], 401)
                ->header('Cache-Control', 'no-store')
                ->header('WWW-Authenticate', 'Bearer');
        }

        return $next($request);
    }
}
