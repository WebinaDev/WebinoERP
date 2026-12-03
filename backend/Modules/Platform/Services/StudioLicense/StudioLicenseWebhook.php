<?php

namespace Modules\Platform\Services\StudioLicense;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Platform\Entities\StudioLicense;
use Modules\Platform\Entities\StudioLicenseTenant;

/**
 * Pushes the freshly minted signed envelope (raw JSON body) to the tenant's
 * control-plane webhook (WebinaStudio: POST /api/control/licenses/webhook).
 * Best effort: a failure never rolls back the signed revision.
 */
class StudioLicenseWebhook
{
    public function deliver(StudioLicense $license): string
    {
        $tenant = StudioLicenseTenant::query()->find($license->tenant_id);
        $url = $tenant?->webhook_url;
        if (! $url) {
            return $this->record($license, 'skipped');
        }
        try {
            $res = Http::timeout(max(1, (int) config('studio_license.webhook_timeout')))
                ->withOptions(['allow_redirects' => false])
                ->withBody($license->envelope, 'application/json')
                ->post($url);
            $status = $res->successful() ? 'delivered' : 'http_'.$res->status();
        } catch (\Throwable $e) {
            Log::warning('studio-license webhook failed', ['tenant_id' => $license->tenant_id, 'revision' => $license->revision, 'error' => class_basename($e)]);
            $status = 'error';
        }

        return $this->record($license, $status);
    }

    private function record(StudioLicense $license, string $status): string
    {
        $license->forceFill(['webhook_status' => $status])->save();

        return $status;
    }
}
