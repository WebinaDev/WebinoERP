<?php

namespace Modules\Platform\Console\StudioLicense;

use Illuminate\Console\Command;
use Modules\Platform\Services\StudioLicense\StudioLicenseIssuer;
use Modules\Platform\Services\StudioLicense\StudioLicenseWebhook;

/** Operator CLI for issue/renew/revoke/check; prints the signed (public) envelope. */
class MintCommand extends Command
{
    protected $signature = 'studio-license:mint {operation : issue|renew|revoke|check} {tenant_id}';

    protected $description = 'Issue, renew, revoke or show a signed WebinaStudio licence envelope';

    public function handle(StudioLicenseIssuer $issuer, StudioLicenseWebhook $webhook): int
    {
        $op = (string) $this->argument('operation');
        $tid = (int) $this->argument('tenant_id');
        if ($op === 'check') {
            $l = $issuer->latest($tid);
        } else {
            $l = $issuer->mint($tid, $op);
            $webhook->deliver($l);
        }
        if (! $l) {
            $this->error('No licence.');

            return self::FAILURE;
        }
        $this->line(json_encode(['license' => $l->envelopeArray(), 'revision' => $l->revision, 'webhook' => $l->webhook_status], JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
