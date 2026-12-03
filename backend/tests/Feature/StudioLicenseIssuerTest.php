<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Platform\Services\StudioLicense\StudioLicenseIssuer;
use Modules\Platform\Services\StudioLicense\StudioLicenseSecrets;
use Tests\TestCase;

class StudioLicenseIssuerTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $token;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/studio-license-test-'.bin2hex(random_bytes(4));
        config([
            'studio_license.key_file' => $this->dir.'/key.json',
            'studio_license.api_token_file' => $this->dir.'/api-token',
            'studio_license.api_token' => '',
        ]);
        $this->app->forgetInstance(StudioLicenseSecrets::class);
        $secrets = app(StudioLicenseSecrets::class);
        $pub = $secrets->generate('test-key-1');
        $secrets->generateApiToken();
        $this->publicKey = $pub['public_key'];
        $this->token = trim(file_get_contents($this->dir.'/api-token'));
        app(StudioLicenseIssuer::class)->upsertTenant(900001, [
            'name' => 'test',
            'domains' => ['test-studio-001.webina.dev'],
            'modules' => ['core', 'content', 'shop'],
            'limits' => ['sites' => 1, 'storage_mb' => 1024],
            'term_days' => 30,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function op(string $op, array $body = ['tenant_id' => 900001], ?string $token = null)
    {
        return $this->postJson('/api/v1/licenses/'.$op, $body, ['Authorization' => 'Bearer '.($token ?? $this->token)]);
    }

    public function test_key_file_is_private_and_keys_endpoint_exposes_public_key_only(): void
    {
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->dir.'/key.json')), -4));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->dir.'/api-token')), -4));
        $res = $this->getJson('/api/v1/licenses/keys')->assertOk();
        $this->assertSame(['test-key-1' => $this->publicKey], $res->json('keys'));
        $this->assertStringNotContainsString('secret', $res->getContent());
    }

    public function test_issued_envelope_verifies_with_public_key_only_and_matches_core_claims(): void
    {
        $res = $this->op('issue')->assertCreated();
        $env = $res->json('license');
        $this->assertSame(['alg', 'key_id', 'payload', 'signature'], array_keys($env));
        $this->assertSame('Ed25519', $env['alg']);
        $this->assertSame('test-key-1', $env['key_id']);
        $raw = base64_decode($env['payload'], true);
        $this->assertTrue(sodium_crypto_sign_verify_detached(base64_decode($env['signature']), "WebinaStudio:license:v1\n".$raw, base64_decode($this->publicKey)));
        $p = json_decode($raw, true);
        $this->assertSame(1, $p['schema']);
        $this->assertSame(900001, $p['tenant_id']);
        $this->assertSame(1, $p['revision']);
        $this->assertSame('active', $p['status']);
        $this->assertSame(['test-studio-001.webina.dev'], $p['domains']);
        $this->assertSame(['core', 'content', 'shop'], $p['modules']);
        $this->assertSame(['sites' => 1, 'storage_mb' => 1024], $p['limits']);
        $this->assertMatchesRegularExpression('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $p['issued_at']);
        $this->assertSame(30 * 86400, strtotime($p['expiry']) - strtotime($p['issued_at']));
        $this->assertSame($env, $this->op('check')->assertOk()->json('license'));
    }

    public function test_tampered_payload_or_wrong_key_fails(): void
    {
        $env = $this->op('issue')->json('license');
        $p = json_decode(base64_decode($env['payload']), true);
        $p['modules'][] = 'mail';
        $tampered = $env;
        $tampered['payload'] = base64_encode(json_encode($p, JSON_UNESCAPED_SLASHES));
        $other = sodium_crypto_sign_publickey(sodium_crypto_sign_keypair());
        $this->assertFalse(sodium_crypto_sign_verify_detached(base64_decode($env['signature']), "WebinaStudio:license:v1\n".base64_decode($env['payload']), $other));
        $this->assertFalse(sodium_crypto_sign_verify_detached(base64_decode($env['signature']), base64_decode($env['payload']), base64_decode($this->publicKey)));
        $this->expectException(\RuntimeException::class);
        StudioLicenseIssuer::verifyWithPublicKey($tampered, $this->publicKey);
    }

    public function test_renew_bumps_revision_and_expiry(): void
    {
        $a = StudioLicenseIssuer::verifyWithPublicKey($this->op('issue')->json('license'), $this->publicKey);
        $b = StudioLicenseIssuer::verifyWithPublicKey($this->op('renew')->assertOk()->json('license'), $this->publicKey);
        $this->assertSame($a['revision'] + 1, $b['revision']);
        $this->assertGreaterThan(strtotime($a['expiry']), strtotime($b['expiry']));
        $this->assertSame('active', $b['status']);
    }

    public function test_renew_and_revoke_expiry_are_exact_under_non_utc_app_timezone(): void
    {
        $tz = date_default_timezone_get();
        date_default_timezone_set('Asia/Tehran');
        config(['app.timezone' => 'Asia/Tehran']);
        try {
            $a = StudioLicenseIssuer::verifyWithPublicKey($this->op('issue')->json('license'), $this->publicKey);
            $b = StudioLicenseIssuer::verifyWithPublicKey($this->op('renew')->json('license'), $this->publicKey);
            $this->assertSame(strtotime($a['expiry']) + 30 * 86400, strtotime($b['expiry']));
            $r = StudioLicenseIssuer::verifyWithPublicKey($this->op('revoke')->json('license'), $this->publicKey);
            $this->assertSame($b['expiry'], $r['expiry']);
            $row = \Modules\Platform\Entities\StudioLicense::query()->where('revision', 3)->first();
            $this->assertSame(strtotime($r['expiry']), $row->expires_at->getTimestamp());
        } finally {
            date_default_timezone_set($tz);
        }
    }

    public function test_revoke_yields_signed_revoked_with_higher_revision(): void
    {
        $this->op('issue');
        $r = StudioLicenseIssuer::verifyWithPublicKey($this->op('revoke')->assertOk()->json('license'), $this->publicKey);
        $this->assertSame('revoked', $r['status']);
        $this->assertSame(2, $r['revision']);
        $this->assertGreaterThan(strtotime($r['issued_at']), strtotime($r['expiry']));
        $this->op('renew')->assertStatus(409);
        $c = StudioLicenseIssuer::verifyWithPublicKey($this->op('check')->json('license'), $this->publicKey);
        $this->assertSame('revoked', $c['status']);
        $n = StudioLicenseIssuer::verifyWithPublicKey($this->op('issue')->json('license'), $this->publicKey);
        $this->assertSame(3, $n['revision']);
        $this->assertSame('active', $n['status']);
    }

    public function test_unauthorized_requests_are_rejected(): void
    {
        foreach (['check', 'issue', 'renew', 'revoke'] as $op) {
            $this->postJson('/api/v1/licenses/'.$op, ['tenant_id' => 900001])->assertStatus(401);
            $this->op($op, ['tenant_id' => 900001], str_repeat('a', 64))->assertStatus(401);
        }
        $this->assertDatabaseCount('studio_licenses', 0);
    }

    public function test_unknown_tenant_and_bad_input(): void
    {
        $this->op('issue', ['tenant_id' => 123])->assertStatus(404);
        $this->op('issue', ['tenant_id' => 'x'])->assertStatus(422);
        $this->op('issue', ['tenant_id' => 900001, 'modules' => ['*']])->assertStatus(422);
        $this->op('issue', ['tenant_id' => 900001, 'domains' => ['https://Bad.Example/']])->assertStatus(422);
        $this->op('check', ['tenant_id' => 900002])->assertStatus(404);
    }

    public function test_webhook_receives_fresh_signed_envelope(): void
    {
        Http::fake(['https://control.example.test/*' => Http::response(['accepted' => true])]);
        app(StudioLicenseIssuer::class)->upsertTenant(900001, ['webhook_url' => 'https://control.example.test/api/control/licenses/webhook']);
        $this->op('revoke')->assertStatus(409);
        $this->op('issue')->assertCreated()->assertJsonPath('webhook', 'delivered');
        Http::assertSent(function ($req) {
            $env = json_decode($req->body(), true);

            return $req->url() === 'https://control.example.test/api/control/licenses/webhook'
                && StudioLicenseIssuer::verifyWithPublicKey($env, $this->publicKey)['status'] === 'active';
        });
    }

    public function test_fails_closed_without_token_configuration(): void
    {
        @unlink($this->dir.'/api-token');
        $this->op('issue')->assertStatus(503);
    }
}
