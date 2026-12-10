<?php

namespace Database\Seeders\Support;

use RuntimeException;

/**
 * Keeps fictional data out of production. Every demo seeder (DemoSeeder and each seeder it calls,
 * which can also be run alone with --class) calls this first. In production (APP_ENV=production,
 * the platform's app and its staging slot, which share the production database) it always refuses:
 * DEMO_SEED_ALLOWED cannot turn it back on, so a seed step with that setting cannot bring the
 * purged demo accounts back. Elsewhere DemoSeeder and DemoLoginSeeder also need DEMO_SEED_ALLOWED.
 */
final class DemoGuard
{
    public static function refuseInProduction(string $seeder): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException("{$seeder} creates fictional demo data and never runs in production (APP_ENV=production), whatever DEMO_SEED_ALLOWED says.");
        }
    }
}
