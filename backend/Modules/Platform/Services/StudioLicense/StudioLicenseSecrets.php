<?php

namespace Modules\Platform\Services\StudioLicense;

use RuntimeException;

/**
 * Loads the Ed25519 signing key and operator token. Secret material never
 * leaves this class except as the in-memory signing operation.
 */
class StudioLicenseSecrets
{
    private ?array $key = null;

    public function hasSigningKey(): bool
    {
        return is_file((string) config('studio_license.key_file'));
    }

    /** @return array{key_id:string, public_key:string} public data only */
    public function publicKey(): array
    {
        $k = $this->load();

        return ['key_id' => $k['key_id'], 'public_key' => $k['public_key_b64']];
    }

    public function sign(string $bytes): string
    {
        $k = $this->load();
        $secret = base64_decode($k['secret_key_b64'], true);
        try {
            return sodium_crypto_sign_detached($bytes, $secret);
        } finally {
            sodium_memzero($secret);
        }
    }

    public function apiToken(): ?string
    {
        $env = (string) config('studio_license.api_token');
        if (strlen($env) >= 32) {
            return $env;
        }
        $file = (string) config('studio_license.api_token_file');
        if ($file !== '' && is_file($file) && is_readable($file)) {
            $t = trim((string) file_get_contents($file));
            if (strlen($t) >= 32) {
                return $t;
            }
        }

        return null;
    }

    /**
     * Generate a key pair and write it to the key file with mode 0600.
     * Refuses to overwrite an existing key. Returns PUBLIC data only.
     *
     * @return array{key_id:string, public_key:string}
     */
    public function generate(?string $keyId = null): array
    {
        $file = (string) config('studio_license.key_file');
        if (is_file($file)) {
            throw new RuntimeException('Signing key already exists; refusing to overwrite.');
        }
        $dir = dirname($file);
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('Cannot create key directory.');
        }
        @chmod($dir, 0700);
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        $keyId ??= 'webina-dev-ed25519-'.gmdate('Ymd').'-'.substr(hash('sha256', $public), 0, 8);
        $json = json_encode([
            'alg' => 'Ed25519',
            'key_id' => $keyId,
            'public_key_b64' => base64_encode($public),
            'secret_key_b64' => base64_encode($secret),
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ], JSON_UNESCAPED_SLASHES);
        sodium_memzero($secret);
        sodium_memzero($pair);
        $old = umask(0077);
        try {
            $fh = fopen($file, 'x');
            if ($fh === false) {
                throw new RuntimeException('Cannot create key file.');
            }
            fwrite($fh, $json);
            fclose($fh);
        } finally {
            umask($old);
        }
        chmod($file, 0600);
        $this->key = null;

        return ['key_id' => $keyId, 'public_key' => base64_encode($public)];
    }

    /** Create the operator token file (0600) if missing. Never returns the token. */
    public function generateApiToken(): string
    {
        $file = (string) config('studio_license.api_token_file');
        if (is_file($file)) {
            return 'exists';
        }
        $dir = dirname($file);
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $old = umask(0077);
        try {
            file_put_contents($file, bin2hex(random_bytes(32)));
        } finally {
            umask($old);
        }
        chmod($file, 0600);

        return 'created';
    }

    private function load(): array
    {
        if ($this->key !== null) {
            return $this->key;
        }
        $file = (string) config('studio_license.key_file');
        if (! is_file($file) || ! is_readable($file)) {
            throw new RuntimeException('Licence signing key is not configured.');
        }
        $k = json_decode((string) file_get_contents($file), true);
        $secret = is_array($k) ? base64_decode((string) ($k['secret_key_b64'] ?? ''), true) : false;
        $public = is_array($k) ? base64_decode((string) ($k['public_key_b64'] ?? ''), true) : false;
        if (! is_array($k) || ($k['alg'] ?? null) !== 'Ed25519' || ! is_string($k['key_id'] ?? null)
            || $secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
            || $public === false || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || ! hash_equals($public, sodium_crypto_sign_publickey_from_secretkey($secret))) {
            throw new RuntimeException('Licence signing key file is invalid.');
        }
        sodium_memzero($secret);

        return $this->key = $k;
    }
}
