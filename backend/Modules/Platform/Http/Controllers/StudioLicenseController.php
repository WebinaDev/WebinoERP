<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\Platform\Services\StudioLicense\LicenseStateConflict;
use Modules\Platform\Services\StudioLicense\StudioLicenseIssuer;
use Modules\Platform\Services\StudioLicense\StudioLicenseSecrets;
use Modules\Platform\Services\StudioLicense\StudioLicenseWebhook;
use Modules\Platform\Services\StudioLicense\TenantNotRegistered;

/**
 * POST /api/v1/licenses/{check,issue,renew,revoke}  body {tenant_id}  -> {license: <envelope>}
 * GET  /api/v1/licenses/keys                                         -> {keys: {key_id: public_key_b64}}
 */
class StudioLicenseController
{
    public function __construct(
        private StudioLicenseIssuer $issuer,
        private StudioLicenseWebhook $webhook,
        private StudioLicenseSecrets $secrets,
    ) {}

    public function keys(): JsonResponse
    {
        if (! $this->secrets->hasSigningKey()) {
            return $this->json(['message' => 'Licence issuer is not configured.'], 503);
        }
        $pub = $this->secrets->publicKey();

        return $this->json(['alg' => 'Ed25519', 'keys' => [$pub['key_id'] => $pub['public_key']]]);
    }

    public function check(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        if ($tenantId === null) {
            return $this->json(['message' => 'tenant_id must be a positive integer.'], 422);
        }
        $latest = $this->issuer->latest($tenantId);
        if (! $latest) {
            return $this->json(['message' => 'No licence for this tenant.'], 404);
        }

        return $this->json(['license' => $latest->envelopeArray()]);
    }

    public function issue(Request $request): JsonResponse
    {
        return $this->mint($request, 'issue');
    }

    public function renew(Request $request): JsonResponse
    {
        return $this->mint($request, 'renew');
    }

    public function revoke(Request $request): JsonResponse
    {
        return $this->mint($request, 'revoke');
    }

    private function mint(Request $request, string $op): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        if ($tenantId === null) {
            return $this->json(['message' => 'tenant_id must be a positive integer.'], 422);
        }
        if (! $this->secrets->hasSigningKey()) {
            return $this->json(['message' => 'Licence issuer is not configured.'], 503);
        }
        $overrides = $op === 'issue'
            ? array_intersect_key($request->json()->all(), array_flip(['domains', 'modules', 'limits', 'term_days', 'webhook_url']))
            : [];
        try {
            $license = $this->issuer->mint($tenantId, $op, $overrides, $request->ip());
        } catch (TenantNotRegistered) {
            return $this->json(['message' => 'Tenant is not registered with the issuer.'], 404);
        } catch (LicenseStateConflict $e) {
            return $this->json(['message' => $e->getMessage()], 409);
        } catch (InvalidArgumentException $e) {
            return $this->json(['message' => $e->getMessage()], 422);
        }
        $webhook = $this->webhook->deliver($license);

        return $this->json(['license' => $license->envelopeArray(), 'revision' => $license->revision, 'webhook' => $webhook], $op === 'issue' ? 201 : 200);
    }

    private function tenantId(Request $request): ?int
    {
        $v = $request->json('tenant_id', $request->input('tenant_id'));

        return is_int($v) && $v > 0 ? $v : null;
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES)->header('Cache-Control', 'no-store');
    }
}
