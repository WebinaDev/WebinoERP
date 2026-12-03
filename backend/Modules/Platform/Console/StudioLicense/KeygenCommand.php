<?php

namespace Modules\Platform\Console\StudioLicense;

use Illuminate\Console\Command;
use Modules\Platform\Services\StudioLicense\StudioLicenseSecrets;

/** Generates the Ed25519 signing key ON THIS SERVER. Prints public data only. */
class KeygenCommand extends Command
{
    protected $signature = 'studio-license:keygen {--key-id= : Optional key ring identifier} {--token : Also create the operator API token file (value is never printed)}';

    protected $description = 'Generate the WebinaStudio licence Ed25519 signing key (private key stays in a 0600 file)';

    public function handle(StudioLicenseSecrets $secrets): int
    {
        if ($secrets->hasSigningKey()) {
            $pub = $secrets->publicKey();
            $this->warn('Signing key already exists; not overwritten.');
        } else {
            $pub = $secrets->generate($this->option('key-id') ?: null);
            $this->info('Signing key generated.');
        }
        $this->line('key_id: '.$pub['key_id']);
        $this->line('public_key_b64: '.$pub['public_key']);
        $this->line('WEBINA_LICENSE_PUBLIC_KEYS='.json_encode([$pub['key_id'] => $pub['public_key']], JSON_UNESCAPED_SLASHES));
        if ($this->option('token')) {
            $this->line('api_token_file: '.$secrets->generateApiToken().' at '.config('studio_license.api_token_file'));
        }

        return self::SUCCESS;
    }
}
