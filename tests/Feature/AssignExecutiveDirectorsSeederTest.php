<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\StaffAccountCreated;
use Database\Seeders\AssignExecutiveDirectorsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * Database\Seeders\AssignExecutiveDirectorsSeeder: app:assign-executive-director from the platform's seed
 * step, the people from config (portal.assign_executive_directors), failing loudly, safe to repeat.
 */
class AssignExecutiveDirectorsSeederTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        Notification::fake();
    }

    private function seedDirectors(): string
    {
        Artisan::call('db:seed', ['--class' => AssignExecutiveDirectorsSeeder::class, '--force' => true]);

        return Artisan::output();
    }

    public function test_the_setting_defaults_to_the_three_executive_directors(): void
    {
        $this->assertSame(
            [
                ['email' => 'aglorioso@shninc.org', 'name' => 'Anne Glorioso', 'position' => 1],
                ['email' => 'aszap@shninc.org', 'name' => 'Allie Szczepaniak', 'position' => 2],
                ['email' => 'agranchi@shninc.org', 'name' => 'Angela Granchi', 'position' => 3],
            ],
            AssignExecutiveDirectorsSeeder::people(config('portal.assign_executive_directors')),
        );
    }

    public function test_with_the_setting_absent_it_creates_the_three_executive_directors(): void
    {
        $this->seedDirectors();

        foreach (['aglorioso@shninc.org', 'aszap@shninc.org', 'agranchi@shninc.org'] as $email) {
            $user = User::where('email', $email)->sole();
            $this->assertSame([Role::ExecutiveDirector->value], $user->getRoleNames()->all());
            Notification::assertSentToTimes($user, StaffAccountCreated::class, 1);
        }

        $this->assertSame(3, User::role(Role::ExecutiveDirector->value)->count());
    }

    public function test_the_list_is_split_into_people(): void
    {
        $this->assertSame(
            [
                ['email' => 'ann@example.com', 'name' => 'Ann Lee', 'position' => 1],
                ['email' => 'bo@example.com', 'name' => '', 'position' => 2],
            ],
            AssignExecutiveDirectorsSeeder::people(' Ann@Example.com : Ann Lee ;; bo@example.com ; ann@example.com:Again '),
        );
        $this->assertSame([], AssignExecutiveDirectorsSeeder::people(''));
    }

    public function test_it_creates_each_person_as_an_executive_director_and_emails_the_link(): void
    {
        config(['portal.assign_executive_directors' => 'ann@example.com:Ann Lee; bo@example.com:Bo Ruiz']);

        $output = $this->seedDirectors();

        $this->assertStringContainsString('Created ann@example.com as the Executive Director', $output);

        foreach (['ann@example.com' => 'Ann Lee', 'bo@example.com' => 'Bo Ruiz'] as $email => $name) {
            $user = User::where('email', $email)->sole();
            $this->assertSame($name, $user->name);
            $this->assertSame([Role::ExecutiveDirector->value], $user->getRoleNames()->all());
            Notification::assertSentToTimes($user, StaffAccountCreated::class, 1);
        }

        $this->assertSame(2, AuditLog::where('action', 'executive_director_assigned')->count());
    }

    public function test_a_second_run_changes_nothing_and_sends_no_second_email(): void
    {
        config(['portal.assign_executive_directors' => 'ann@example.com:Ann Lee']);

        $this->seedDirectors();
        $output = $this->seedDirectors();

        $this->assertStringContainsString('already the Executive Director', $output);
        $this->assertSame(1, User::where('email', 'ann@example.com')->count());
        Notification::assertSentToTimes(User::where('email', 'ann@example.com')->sole(), StaffAccountCreated::class, 1);
        $this->assertSame(1, AuditLog::where('action', 'executive_director_assigned')->count());
    }

    public function test_an_existing_staff_account_is_promoted_without_a_name(): void
    {
        $coordinator = $this->staff(Role::MembershipCoordinator);
        config(['portal.assign_executive_directors' => $coordinator->email]);

        $this->seedDirectors();

        $this->assertSame([Role::ExecutiveDirector->value], $coordinator->fresh()->getRoleNames()->all());
        Notification::assertNothingSent();
    }

    public function test_it_fails_when_nobody_is_listed(): void
    {
        config(['portal.assign_executive_directors' => '']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Nobody listed');

        $this->seedDirectors();
    }

    public function test_it_fails_without_naming_the_address_when_a_new_person_has_no_name(): void
    {
        config(['portal.assign_executive_directors' => 'ann@example.com:Ann Lee; bo@example.com']);

        try {
            $this->seedDirectors();
            $this->fail('The run should have failed.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('person 2 of 2', $e->getMessage());
            $this->assertStringNotContainsString('bo@example.com', strtok($e->getMessage(), "\n"));
        }

        // The first person was already done; a repeat with the name added finishes the rest.
        $this->assertTrue(User::where('email', 'ann@example.com')->exists());
        $this->assertFalse(User::where('email', 'bo@example.com')->exists());
    }

    public function test_a_members_account_is_refused(): void
    {
        $member = $this->member();
        config(['portal.assign_executive_directors' => $member->email.':Some Name']);

        $this->expectException(RuntimeException::class);

        try {
            $this->seedDirectors();
        } finally {
            $this->assertFalse($member->fresh()->isExecutiveDirector());
        }
    }
}
