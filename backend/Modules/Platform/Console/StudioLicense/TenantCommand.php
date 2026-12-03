<?php

namespace Modules\Platform\Console\StudioLicense;

use Illuminate\Console\Command;
use Modules\Platform\Services\StudioLicense\StudioLicenseIssuer;

class TenantCommand extends Command
{
    protected $signature = 'studio-license:tenant {tenant_id : Positive integer catalog id}
        {--name=} {--domain=* : Literal lowercase DNS host (repeatable)} {--module=* : Module slug (repeatable)}
        {--limit=* : name=int (repeatable)} {--term-days=} {--webhook-url=} {--test : Mark as a test tenant}';

    protected $description = 'Register or update a WebinaStudio tenant spec with the licence issuer (no licence is minted)';

    public function handle(StudioLicenseIssuer $issuer): int
    {
        $spec = [];
        foreach (['name' => 'name', 'webhook_url' => 'webhook-url'] as $k => $o) {
            if ($this->option($o) !== null) {
                $spec[$k] = $this->option($o);
            }
        }
        if ($this->option('domain')) {
            $spec['domains'] = array_values($this->option('domain'));
        }
        if ($this->option('module')) {
            $spec['modules'] = array_values($this->option('module'));
        }
        if ($this->option('limit')) {
            $spec['limits'] = [];
            foreach ($this->option('limit') as $pair) {
                [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
                $spec['limits'][$k] = ctype_digit($v) ? (int) $v : -1;
            }
        }
        if ($this->option('term-days') !== null) {
            $spec['term_days'] = (int) $this->option('term-days');
        }
        if ($this->option('test')) {
            $spec['is_test'] = true;
        }
        try {
            $t = $issuer->upsertTenant((int) $this->argument('tenant_id'), $spec);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->line(json_encode($t->only(['tenant_id', 'name', 'domains', 'modules', 'limits', 'term_days', 'webhook_url', 'last_revision', 'is_test']), JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
