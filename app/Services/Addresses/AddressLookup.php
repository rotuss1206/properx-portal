<?php

namespace App\Services\Addresses;

use App\Support\UsStates;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * US street addresses from Azure Maps Search (docs/PORTAL.md, "Address lookup"): suggestions while an
 * address is typed, and a check of the finished one. Called from the server only, so the key stays here
 * and the browser contacts nobody new.
 *
 * It helps and never blocks: without a key it is off, and when Azure Maps fails or is slow the address is
 * taken as typed. Addresses are not logged.
 */
class AddressLookup
{
    private const API_VERSION = '2026-01-01';

    /** The United States with Alaska and Hawaii: autocomplete needs an area to search in. */
    private const UNITED_STATES = '-179.2,18.9,-66.9,71.5';

    public const MIN_LENGTH = 4;

    public function enabled(): bool
    {
        return (string) config('services.azure_maps.key') !== '';
    }

    /**
     * @return list<array{line1: string, city: string, state: string, zip: string}>
     */
    public function suggest(string $text): array
    {
        $text = trim($text);

        if (! $this->enabled() || mb_strlen($text) < self::MIN_LENGTH) {
            return [];
        }

        $features = $this->get('geocode:autocomplete', [
            'query' => $text,
            'countryRegion' => 'US',
            'bbox' => self::UNITED_STATES,
            'resultTypeGroups' => 'Address',
            'resultTypes' => 'Address',
            'top' => 5,
        ]) ?? [];

        $addresses = array_filter(array_map($this->address(...), $features));

        return array_values(array_unique($addresses, SORT_REGULAR));
    }

    /**
     * Null when there is no answer (off, or Azure Maps failed): the address is then taken as typed.
     *
     * @param  array<string, string>  $address
     */
    public function check(array $address): ?AddressCheck
    {
        if (! $this->enabled()) {
            return null;
        }

        $features = $this->get('geocode', [
            'addressLine' => $address['line1'],
            'locality' => $address['city'],
            'adminDistrict' => $address['state'],
            'postalCode' => substr($address['zip'], 0, 5),
            'countryRegion' => 'US',
            'top' => 1,
        ]);

        if ($features === null) {
            return null;
        }

        $properties = $features[0]['properties'] ?? [];
        $found = isset($features[0]) ? $this->address($features[0]) : null;

        // Only the street, the city or the ZIP area was found, not the address.
        if ($found === null || ($properties['confidence'] ?? '') === 'Low' || in_array('UpHierarchy', $properties['matchCodes'] ?? [], true)) {
            return new AddressCheck(false);
        }

        // The city's name is not compared: many places have a postal name and another one.
        $same = $found['state'] === $address['state']
            && $found['zip'] === substr($address['zip'], 0, 5)
            && $this->houseNumber($found['line1']) === $this->houseNumber($address['line1']);

        return $same ? new AddressCheck(true) : new AddressCheck(false, $found);
    }

    private function houseNumber(string $line): string
    {
        return strtolower(strtok(trim($line), ' ') ?: '');
    }

    /**
     * A complete street address from a result, or null.
     *
     * @param  array<string, mixed>  $feature
     * @return array{line1: string, city: string, state: string, zip: string}|null
     */
    private function address(array $feature): ?array
    {
        $address = $feature['properties']['address'] ?? [];
        $state = strtoupper((string) ($address['adminDistricts'][0]['shortName'] ?? ''));
        $zip = substr((string) ($address['postalCode'] ?? ''), 0, 5);
        $line = trim((string) ($address['addressLine'] ?? ''));
        $city = trim((string) ($address['locality'] ?? ''));

        if (($feature['properties']['type'] ?? '') !== 'Address' || $line === '' || $city === '' || ! isset(UsStates::ALL[$state]) || ! preg_match('/^\d{5}$/', $zip)) {
            return null;
        }

        return ['line1' => $line, 'city' => $city, 'state' => $state, 'zip' => $zip];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>|null The results, or null when Azure Maps gave no usable answer.
     */
    private function get(string $path, array $query): ?array
    {
        try {
            $response = $this->client()->get($path, ['api-version' => self::API_VERSION, ...$query]);
        } catch (Throwable $e) {
            // Its message holds the URL, and so the address.
            Log::warning('Address lookup: Azure Maps could not be reached.', ['request' => $path, 'exception' => $e::class]);

            return null;
        }

        $features = $response->successful() ? $response->json('features') : null;

        if (! is_array($features)) {
            Log::warning('Address lookup: Azure Maps did not answer as expected.', ['request' => $path, 'status' => $response->status()]);

            return null;
        }

        return array_values(array_filter($features, is_array(...)));
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl('https://atlas.microsoft.com')
            ->withHeaders(['subscription-key' => (string) config('services.azure_maps.key')])
            ->acceptJson()
            ->connectTimeout(2)
            ->timeout(4);
    }
}
