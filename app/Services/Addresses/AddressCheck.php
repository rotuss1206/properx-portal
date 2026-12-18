<?php

namespace App\Services\Addresses;

/**
 * What the address service says about an address someone typed (AddressLookup::check).
 */
final readonly class AddressCheck
{
    /**
     * @param  array{line1: string, city: string, state: string, zip: string}|null  $suggestion  The closest known address, when it is another one.
     */
    public function __construct(public bool $confirmed, public ?array $suggestion = null) {}
}
