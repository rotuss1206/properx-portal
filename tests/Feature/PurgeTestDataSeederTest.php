<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use Database\Seeders\PurgeTestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * Database\Seeders\PurgeTestDataSeeder: app:purge-test-data from the platform's seed step, selected by
 * config (portal.purge), a dry run unless force, failing loudly, safe to repeat.
 */
class PurgeTestDataSeederTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->staff(Role::ExecutiveDirector)->update(['email' => 'anne@properx.org']);
    }

    private function seedPurge(): string
    {
        Artisan::call('db:seed', ['--class' => PurgeTestDataSeeder::class, '--force' => true]);

        return Artisan::output();
    }

    public function test_the_settings_default_to_nothing_and_a_dry_run(): void
    {
        $this->assertSame('', config('portal.purge.emails'));
        $this->assertFalse(config('portal.purge.demo'));
        $this->assertFalse(config('portal.purge.force'));
    }

    public function test_the_email_list_is_split_on_commas_and_blanks(): void
    {
        $this->assertSame(['a@example.com', 'b@example.com', 'c@example.com'], PurgeTestDataSeeder::emails(' a@example.com, b@example.com;;c@example.com ,a@example.com, '));
        $this->assertSame([], PurgeTestDataSeeder::emails(''));
    }

    public function test_without_force_it_is_a_dry_run(): void
    {
        $member = $this->member();
        $member->update(['email' => 'test.one@example.com']);
        config(['portal.purge.emails' => 'test.one@example.com']);

        $output = $this->seedPurge();

        $this->assertStringContainsString('test.one@example.com', $output);
        $this->assertStringContainsString('Dry run: nothing was removed', $output);
        $this->assertModelExists($member);
    }

    public function test_with_force_it_removes_the_listed_accounts_and_a_second_run_finds_nothing(): void
    {
        $one = $this->member();
        $one->update(['email' => 'test.one@example.com']);
        $two = $this->member();
        $two->update(['email' => 'test.two@example.com']);
        $kept = $this->member();
        config(['portal.purge.emails' => 'test.one@example.com,test.two@example.com', 'portal.purge.force' => true]);

        $output = $this->seedPurge();

        $this->assertStringContainsString('Removed 2 accounts', $output);
        $this->assertModelMissing($one);
        $this->assertModelMissing($two);
        $this->assertModelExists($kept);

        // A slot restart runs the seed step again with the same settings.
        $output = $this->seedPurge();

        $this->assertStringContainsString('Nothing to remove', $output);
        $this->assertModelExists($kept);
        $this->assertSame(1, AuditLog::query()->where('action', 'test_data_purged')->count());
    }

    public function test_demo_passes_the_demo_selection(): void
    {
        $demo = $this->member();
        $demo->update(['email' => 'member07@properx.test']);
        config(['portal.purge.demo' => true, 'portal.purge.force' => true]);

        $output = $this->seedPurge();

        $this->assertStringContainsString('--demo lists', $output);
        $this->assertModelMissing($demo);
    }

    public function test_nothing_selected_fails_the_run(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('app:purge-test-data failed');

        app(PurgeTestDataSeeder::class)->run();
    }

    public function test_a_refused_selection_fails_the_run_and_removes_nothing(): void
    {
        config(['portal.purge.emails' => 'anne@properx.org', 'portal.purge.force' => true]);

        try {
            app(PurgeTestDataSeeder::class)->run();
            $this->fail('The seeder succeeded although the command refused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('every Executive Director', $exception->getMessage());
        }

        $this->assertDatabaseHas('users', ['email' => 'anne@properx.org']);
    }

    public function test_an_invalid_email_fails_the_run(): void
    {
        config(['portal.purge.emails' => 'not-an-email']);

        $this->expectException(RuntimeException::class);

        app(PurgeTestDataSeeder::class)->run();
    }
}
