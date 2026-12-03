<?php

namespace Modules\Platform\Services\StudioLicense;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Platform\Entities\StudioLicense;
use Modules\Platform\Entities\StudioLicenseTenant;
use RuntimeException;

/**
 * Mints signed WebinaStudio licence envelopes that the Core verifier
 * (apps/backend/app/Core/Licensing/LicenseSignature.php) accepts:
 * {alg:"Ed25519", key_id, payload:b64(json), signature:b64(sign("WebinaStudio:license:v1\n".json))}.
 */
class StudioLicenseIssuer
{
    public const DOMAIN_RE = '/\A(?=.{1,253}\z)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+\z/D';

    public const MODULE_RE = '/\A[a-z0-9][a-z0-9_-]{0,99}\z/D';

    public function __construct(private StudioLicenseSecrets $secrets) {}

    /** Register or update a tenant spec (no licence is minted). */
    public function upsertTenant(int $tenantId, array $spec): StudioLicenseTenant
    {
        if ($tenantId <= 0) {
            throw new InvalidArgumentException('tenant_id must be a positive integer.');
        }
        $tenant = StudioLicenseTenant::query()->find($tenantId) ?? new StudioLicenseTenant(['tenant_id' => $tenantId, 'last_revision' => 0]);
        $data = $this->validateSpec($spec, $tenant->exists ? $tenant : null);
        $tenant->fill($data);
        $tenant->tenant_id = $tenantId;
        $tenant->save();

        return $tenant;
    }

    public function latest(int $tenantId): ?StudioLicense
    {
        return StudioLicense::query()->where('tenant_id', $tenantId)->orderByDesc('revision')->first();
    }

    /**
     * @param  'issue'|'renew'|'revoke'  $operation
     */
    public function mint(int $tenantId, string $operation, array $overrides = [], ?string $ip = null): StudioLicense
    {
        if (! in_array($operation, ['issue', 'renew', 'revoke'], true)) {
            throw new InvalidArgumentException('Unknown operation.');
        }

        return DB::transaction(function () use ($tenantId, $operation, $overrides, $ip) {
            /** @var StudioLicenseTenant|null $tenant */
            $tenant = StudioLicenseTenant::query()->whereKey($tenantId)->lockForUpdate()->first();
            if (! $tenant) {
                throw new TenantNotRegistered;
            }
            if ($overrides !== [] && $operation === 'issue') {
                $tenant->fill($this->validateSpec($overrides, $tenant));
            }
            $latest = StudioLicense::query()->where('tenant_id', $tenantId)->orderByDesc('revision')->first();
            $now = time();
            // Signed payload is the source of truth (UTC); DB datetime columns follow app timezone.
            $latestExpiry = $latest ? $this->signedExpiry($latest) : null;
            $term = max(1, (int) $tenant->term_days) * 86400;

            if ($operation === 'renew') {
                if (! $latest || $latest->status !== 'active') {
                    throw new LicenseStateConflict('No active licence to renew.');
                }
                $expiry = max($now, $latestExpiry) + $term;
            } elseif ($operation === 'revoke') {
                if (! $latest) {
                    throw new LicenseStateConflict('No licence to revoke.');
                }
                $expiry = max($now + 86400, $latestExpiry);
            } else {
                $expiry = $now + $term;
            }

            $revision = max((int) $tenant->last_revision, (int) ($latest?->revision ?? 0)) + 1;
            $payload = [
                'schema' => 1,
                'tenant_id' => (int) $tenant->tenant_id,
                'revision' => $revision,
                'status' => $operation === 'revoke' ? 'revoked' : 'active',
                'domains' => array_values($tenant->domains),
                'modules' => array_values($tenant->modules),
                'limits' => (object) ($tenant->limits ?? []),
                'issued_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
                'expiry' => gmdate('Y-m-d\TH:i:s\Z', $expiry),
            ];
            $envelope = $this->sign($payload);

            $tenant->last_revision = $revision;
            $tenant->save();

            return StudioLicense::query()->create([
                'tenant_id' => $tenant->tenant_id,
                'revision' => $revision,
                'operation' => $operation,
                'status' => $payload['status'],
                'key_id' => $envelope['key_id'],
                'envelope' => json_encode($envelope, JSON_UNESCAPED_SLASHES),
                'payload_sha256' => hash('sha256', base64_decode($envelope['payload'])),
                'issued_at' => \Illuminate\Support\Carbon::createFromTimestamp($now)->setTimezone(config('app.timezone')),
                'expires_at' => \Illuminate\Support\Carbon::createFromTimestamp($expiry)->setTimezone(config('app.timezone')),
                'requested_ip' => $ip,
            ]);
        });
    }

    private function signedExpiry(StudioLicense $license): int
    {
        $p = json_decode((string) base64_decode($license->envelopeArray()['payload'] ?? '', true), true);
        $t = is_array($p) && is_string($p['expiry'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:s\\Z', $p['expiry'], new \DateTimeZone('UTC')) : false;
        if (! $t) {
            throw new RuntimeException('Stored licence has no valid signed expiry.');
        }

        return $t->getTimestamp();
    }

    /** @return array{alg:string,key_id:string,payload:string,signature:string} */
    public function sign(array $payload): array
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($json) > 65536) {
            throw new RuntimeException('Licence payload too large.');
        }
        $pub = $this->secrets->publicKey();
        $sig = $this->secrets->sign(config('studio_license.signed_prefix').$json);

        return [
            'alg' => 'Ed25519',
            'key_id' => $pub['key_id'],
            'payload' => base64_encode($json),
            'signature' => base64_encode($sig),
        ];
    }

    /** Public-key-only verification, mirroring the Core verifier. Returns decoded claims. */
    public static function verifyWithPublicKey(array $envelope, string $publicKeyB64): array
    {
        $public = base64_decode($publicKeyB64, true);
        $raw = base64_decode((string) ($envelope['payload'] ?? ''), true);
        $sig = base64_decode((string) ($envelope['signature'] ?? ''), true);
        if (($envelope['alg'] ?? null) !== 'Ed25519' || $public === false || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || $raw === false || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES
            || ! sodium_crypto_sign_verify_detached($sig, "WebinaStudio:license:v1\n".$raw, $public)) {
            throw new RuntimeException('Invalid license signature.');
        }

        return json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    }

    private function validateSpec(array $spec, ?StudioLicenseTenant $current): array
    {
        $out = [];
        if (array_key_exists('name', $spec)) {
            $out['name'] = $spec['name'] === null ? null : mb_substr((string) $spec['name'], 0, 191);
        }
        if (array_key_exists('domains', $spec) || ! $current) {
            $domains = $spec['domains'] ?? null;
            if (! is_array($domains) || ! array_is_list($domains) || $domains === [] || count($domains) > 100) {
                throw new InvalidArgumentException('domains must be a non-empty list (max 100).');
            }
            foreach ($domains as $d) {
                if (! is_string($d) || $d !== strtolower($d) || ! preg_match(self::DOMAIN_RE, $d) || filter_var($d, FILTER_VALIDATE_IP) !== false) {
                    throw new InvalidArgumentException('Each domain must be a normalized lowercase literal DNS name.');
                }
            }
            $out['domains'] = array_values(array_unique($domains));
        }
        if (array_key_exists('modules', $spec) || ! $current) {
            $modules = $spec['modules'] ?? [];
            if (! is_array($modules) || ! array_is_list($modules) || count($modules) > 500) {
                throw new InvalidArgumentException('modules must be a list (max 500).');
            }
            foreach ($modules as $m) {
                if (! is_string($m) || ! preg_match(self::MODULE_RE, $m)) {
                    throw new InvalidArgumentException('Invalid module slug: wildcards and dots are not accepted by the v1 verifier.');
                }
            }
            $out['modules'] = array_values(array_unique($modules));
        }
        if (array_key_exists('limits', $spec)) {
            $limits = $spec['limits'] ?? [];
            if (! is_array($limits) || ($limits !== [] && array_is_list($limits))) {
                throw new InvalidArgumentException('limits must be an object of name => non-negative integer.');
            }
            foreach ($limits as $k => $v) {
                if (! is_string($k) || ! is_int($v) || $v < 0) {
                    throw new InvalidArgumentException('limits must be an object of name => non-negative integer.');
                }
            }
            $out['limits'] = $limits;
        }
        if (array_key_exists('term_days', $spec)) {
            $t = $spec['term_days'];
            if (! is_int($t) || $t < 1 || $t > (int) config('studio_license.max_term_days')) {
                throw new InvalidArgumentException('term_days out of range.');
            }
            $out['term_days'] = $t;
        } elseif (! $current) {
            $out['term_days'] = (int) config('studio_license.default_term_days');
        }
        if (array_key_exists('webhook_url', $spec)) {
            $u = $spec['webhook_url'];
            if ($u !== null && $u !== '' && (! is_string($u) || ! str_starts_with($u, 'https://') || filter_var($u, FILTER_VALIDATE_URL) === false)) {
                throw new InvalidArgumentException('webhook_url must be an https URL.');
            }
            $out['webhook_url'] = $u ?: null;
        }
        if (array_key_exists('is_test', $spec)) {
            $out['is_test'] = (bool) $spec['is_test'];
        }

        return $out;
    }
}
