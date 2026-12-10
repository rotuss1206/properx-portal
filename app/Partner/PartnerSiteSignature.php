<?php

namespace App\Partner;

use Psr\Http\Message\RequestInterface;

/**
 * Signs the portal's requests to properx.org ("Send to properx.org"), for the ProPerX Partner Pages
 * plugin (1.4.0, PPX_Portal_Auth there: keep the two in step). No password travels: the site and
 * the portal share a secret (PARTNER_SITE_SIGNING_SECRET), and each request carries
 *
 *   X-PPX-Timestamp   Unix time (the site allows 5 minutes either way)
 *   X-PPX-Nonce       32 hex characters, accepted once
 *   X-PPX-Signature   HMAC-SHA256, hex, over "v1\n{timestamp}\n{nonce}\n{METHOD}\n{target}\n{sha256 of the body}"
 *
 * where target is the path and the query in canonical form. A captured request can be neither
 * replayed nor changed, and the site lets a signed request only read and save partners and upload a logo.
 */
final class PartnerSiteSignature
{
    public static function sign(RequestInterface $request, string $secret, ?int $now = null, ?string $nonce = null): RequestInterface
    {
        $timestamp = (string) ($now ?? time());
        $nonce ??= bin2hex(random_bytes(16));

        $uri = $request->getUri();
        $target = ($uri->getPath() === '' ? '/' : $uri->getPath()).($uri->getQuery() === '' ? '' : '?'.$uri->getQuery());

        return $request
            ->withHeader('X-PPX-Timestamp', $timestamp)
            ->withHeader('X-PPX-Nonce', $nonce)
            ->withHeader('X-PPX-Signature', self::signature($secret, $timestamp, $nonce, $request->getMethod(), $target, (string) $request->getBody()));
    }

    public static function signature(string $secret, string $timestamp, string $nonce, string $method, string $target, string $body): string
    {
        return hash_hmac(
            'sha256',
            implode("\n", ['v1', $timestamp, $nonce, strtoupper($method), self::canonicalTarget($target), hash('sha256', $body)]),
            $secret,
        );
    }

    /**
     * The path as it is, then the query's pairs decoded, sorted and encoded again (RFC 3986), so a
     * proxy that re-encodes or reorders the query does not break the signature.
     */
    public static function canonicalTarget(string $target): string
    {
        [$path, $query] = explode('?', $target, 2) + [1 => ''];

        if ($query === '') {
            return $path;
        }

        $pairs = [];

        foreach (explode('&', $query) as $pair) {
            if ($pair !== '') {
                [$key, $value] = explode('=', $pair, 2) + [1 => ''];
                $pairs[] = rawurlencode(urldecode($key)).'='.rawurlencode(urldecode($value));
            }
        }

        sort($pairs, SORT_STRING);

        return $path.'?'.implode('&', $pairs);
    }
}
