<?php

namespace App\Partner;

/**
 * Pages of the partner area (/partner) in menu order.
 */
final class PartnerMenu
{
    /**
     * Route key => [label, icon in public/portal/img/icons.svg].
     */
    public const PAGES = [
        'dashboard' => ['Dashboard', 'dashboard'],
        'share-kit' => ['Share kit', 'upload'],
        'account' => ['Account', 'profile'],
    ];

    /**
     * @return list<array{key: string, label: string, icon: string, url: string, active: bool}>
     */
    public static function items(?string $current): array
    {
        $items = [];

        foreach (self::PAGES as $key => [$label, $icon]) {
            $items[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'url' => route('partner.'.$key), 'active' => $key === $current];
        }

        return $items;
    }

    public static function label(string $key): string
    {
        return self::PAGES[$key][0];
    }
}
