<?php

namespace Tests\Concerns;

use RuntimeException;

/**
 * A software passkey authenticator for tests: an ES256 key pair that answers WebAuthn
 * registration and sign-in challenges the way a device would ("none" attestation, user verified).
 * The server-side checks of laravel/passkeys run for real against it: challenge, origin, relying
 * party, user verification and the signature.
 */
trait FakesPasskeys
{
    /** @var array{key: \OpenSSLAsymmetricKey, id: string, x: string, y: string}|null */
    private ?array $authenticator = null;

    private function passkeyOrigin(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    private function passkeyRelyingParty(): string
    {
        return (string) parse_url((string) config('app.url'), PHP_URL_HOST);
    }

    /**
     * @return array{key: \OpenSSLAsymmetricKey, id: string, x: string, y: string}
     */
    private function authenticator(): array
    {
        if ($this->authenticator === null) {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])
                ?: throw new RuntimeException('No EC key: '.openssl_error_string());
            $point = openssl_pkey_get_details($key)['ec'];

            $this->authenticator = [
                'key' => $key,
                'id' => random_bytes(32),
                'x' => str_pad($point['x'], 32, "\0", STR_PAD_LEFT),
                'y' => str_pad($point['y'], 32, "\0", STR_PAD_LEFT),
            ];
        }

        return $this->authenticator;
    }

    /**
     * The device's answer to registration options (the "credential" of POST .../passkey).
     *
     * @param  array<string, mixed>  $options  as the options route returns them
     * @return array<string, mixed>
     */
    private function passkeyAttestation(array $options): array
    {
        $device = $this->authenticator();

        // COSE key: kty EC2 (1: 2), alg ES256 (3: -7), crv P-256 (-1: 1), x (-2), y (-3).
        $publicKey = "\xA5\x01\x02\x03\x26\x20\x01\x21\x58\x20".$device['x']."\x22\x58\x20".$device['y'];

        // Flags: user present, user verified, attested credential data follows.
        $authData = hash('sha256', $this->passkeyRelyingParty(), true)
            ."\x45"
            .pack('N', 0)
            .str_repeat("\0", 16)
            .pack('n', strlen($device['id'])).$device['id']
            .$publicKey;

        $attestationObject = "\xA3"
            .$this->cborText('fmt').$this->cborText('none')
            .$this->cborText('attStmt')."\xA0"
            .$this->cborText('authData').$this->cborBytes($authData);

        return [
            'id' => $this->base64Url($device['id']),
            'rawId' => $this->base64Url($device['id']),
            'type' => 'public-key',
            'clientExtensionResults' => (object) [],
            'response' => [
                'clientDataJSON' => $this->base64Url($this->clientData('webauthn.create', $options['challenge'])),
                'attestationObject' => $this->base64Url($attestationObject),
                'transports' => ['internal'],
            ],
        ];
    }

    /**
     * The device's answer to sign-in options (the "credential" of POST /security/passkey).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function passkeyAssertion(array $options, string $userHandle): array
    {
        $device = $this->authenticator();
        $clientData = $this->clientData('webauthn.get', $options['challenge']);

        // Flags: user present, user verified.
        $authData = hash('sha256', $this->passkeyRelyingParty(), true)."\x05".pack('N', 0);

        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $device['key'], OPENSSL_ALGO_SHA256);

        return [
            'id' => $this->base64Url($device['id']),
            'rawId' => $this->base64Url($device['id']),
            'type' => 'public-key',
            'clientExtensionResults' => (object) [],
            'response' => [
                'clientDataJSON' => $this->base64Url($clientData),
                'authenticatorData' => $this->base64Url($authData),
                'signature' => $this->base64Url($signature),
                'userHandle' => $this->base64Url($userHandle),
            ],
        ];
    }

    private function clientData(string $type, string $challenge): string
    {
        return json_encode([
            'type' => $type,
            'challenge' => $challenge,
            'origin' => $this->passkeyOrigin(),
            'crossOrigin' => false,
        ], JSON_UNESCAPED_SLASHES);
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private function cborText(string $text): string
    {
        return chr(0x60 + strlen($text)).$text;
    }

    private function cborBytes(string $bytes): string
    {
        $length = strlen($bytes);

        return match (true) {
            $length < 24 => chr(0x40 + $length),
            $length < 256 => "\x58".chr($length),
            default => "\x59".pack('n', $length),
        }.$bytes;
    }
}
