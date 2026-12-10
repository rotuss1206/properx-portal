<?php

namespace Tests\Feature\Security;

use App\Auth\AccountAccess;
use App\Enums\Role;
use App\Http\Middleware\RejectDisabledAccounts;
use App\Models\AuditLog;
use App\Models\LicenseDocument;
use App\Models\User;
use App\Services\Documents\DocumentVault;
use App\Support\ProductionSafeguards;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Pdo\Mysql;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * Safeguards added after the HIPAA review: views of a person's record are audited, an account is
 * disabled rather than deleted, a changed password signs out other devices, sign-in failures are
 * logged, and production refuses weak session or database settings.
 */
class AccountSafeguardsTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
    }

    private function sessionRow(User $user, string $id): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    }

    public function test_staff_opening_a_members_record_in_nova_is_audited_and_lists_are_not(): void
    {
        $member = $this->member();
        $coordinator = $this->staff(Role::MembershipCoordinator);

        $this->actingAs($coordinator)->getJson('/nova-api/members')->assertOk();
        $this->assertSame(0, AuditLog::where('action', 'record_viewed')->count());

        $this->getJson("/nova-api/members/{$member->id}")->assertOk();
        $this->getJson("/nova-api/member-profiles/{$member->memberProfile->id}")->assertOk();

        $views = AuditLog::where('action', 'record_viewed')->orderBy('id')->get();

        $this->assertCount(2, $views);
        $this->assertSame([$coordinator->id, $coordinator->id], $views->pluck('user_id')->all());
        $this->assertSame([$member->id, $member->memberProfile->id], $views->pluck('resource_id')->all());
        $this->assertSame($member->memberProfile->getMorphClass(), $views[1]->resource_type);

        // A staff account holds no member record: opening one is not a record view.
        $this->actingAs($this->staff(Role::ExecutiveDirector))->getJson("/nova-api/staff/{$coordinator->id}")->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'record_viewed')->count());
    }

    public function test_a_disabled_account_is_signed_out_and_cannot_come_back(): void
    {
        config(['session.driver' => 'database']);

        $director = $this->staff(Role::ExecutiveDirector);
        $coordinator = $this->staff(Role::MembershipCoordinator);
        $this->sessionRow($coordinator, 'phone');
        $this->sessionRow($director, 'directors');

        $this->actingAs($director)
            ->postJson('/nova-api/staff/action?action=disable-account', ['resources' => (string) $coordinator->id])
            ->assertOk();

        $this->assertTrue($coordinator->fresh()->isDisabled());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $coordinator->id)->count());
        $this->assertTrue(DB::table('sessions')->where('id', 'directors')->exists());
        $this->assertSame($coordinator->id, AuditLog::where('action', 'account_disabled')->sole()->resource_id);

        // Signed in with the right password or an old session: refused on the next request.
        $this->actingAs($coordinator->fresh())->get('/nova/dashboards/main')
            ->assertForbidden()
            ->assertSee('Account disabled')
            ->assertSee(RejectDisabledAccounts::MESSAGE);
        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('action', 'disabled_account_refused')->count());

        $this->actingAs($director)
            ->postJson('/nova-api/staff/action?action=enable-account', ['resources' => (string) $coordinator->id])
            ->assertOk();

        $this->assertFalse($coordinator->fresh()->isDisabled());
        $this->assertSame(1, AuditLog::where('action', 'account_enabled')->count());
    }

    public function test_who_may_disable_an_account(): void
    {
        $director = $this->staff(Role::ExecutiveDirector);
        $coordinator = $this->staff(Role::MembershipCoordinator);
        $member = $this->member();

        $this->assertTrue($director->can('disable', $coordinator));
        $this->assertTrue($coordinator->can('disable', $member));
        $this->assertFalse($director->can('disable', $director));
        $this->assertFalse($director->can('disable', $this->staff(Role::ExecutiveDirector)));
        $this->assertFalse($coordinator->can('disable', $director));
        $this->assertFalse($member->can('disable', $coordinator));

        $this->assertFalse(AccountAccess::enable($member));
        $this->assertTrue(AccountAccess::disable($member));
        $this->assertFalse(AccountAccess::disable($member));
    }

    public function test_staff_who_have_acted_are_disabled_not_deleted_and_the_log_keeps_its_actor(): void
    {
        $director = $this->staff(Role::ExecutiveDirector);
        $newcomer = $this->staff(Role::MembershipCoordinator);
        $veteran = $this->staff(Role::MembershipCoordinator);
        $entry = AuditLog::record('document_verified', user: $veteran);

        $this->assertSame($veteran->id, $entry->actor_id);
        $this->assertTrue($director->can('delete', $newcomer));
        $this->assertFalse($director->can('delete', $veteran));

        // However an account goes (the test-data purge deletes by query), the number stays.
        $member = $this->member();
        $own = AuditLog::record('profile_updated', user: $member);
        $member->delete();

        $this->assertNull($own->fresh()->user_id);
        $this->assertSame($member->id, $own->fresh()->actor_id);
    }

    public function test_a_changed_password_signs_out_every_other_session(): void
    {
        config(['session.driver' => 'database']);

        $member = $this->member();
        $other = $this->member();
        $this->sessionRow($member, 'laptop');
        $this->sessionRow($member, 'phone');
        $this->sessionRow($other, 'someone-else');

        // Staff or a reset link change it: every session of that person ends.
        $member->forceFill(['password' => 'a-new-long-password'])->save();

        $this->assertSame(['someone-else'], DB::table('sessions')->pluck('id')->all());

        // Changing a name ends nothing.
        $other->update(['name' => 'Renamed']);
        $this->assertSame(1, DB::table('sessions')->count());
    }

    public function test_deleting_a_member_removes_their_stored_files(): void
    {
        Storage::fake('azure');

        $member = $this->member();
        $path = app(DocumentVault::class)->put('license-documents', 'pdf', '%PDF-1.4 test', true);
        LicenseDocument::factory()->for($member)->create(['stored_filename' => $path]);

        $this->assertCount(1, Storage::disk('azure')->allFiles());

        $member->delete();

        $this->assertCount(0, Storage::disk('azure')->allFiles());
        $this->assertSame(0, LicenseDocument::count());
    }

    public function test_failed_sign_ins_and_lockouts_are_audited_without_the_address_typed(): void
    {
        $member = $this->member();

        $this->postJson('/nova/login', ['email' => $member->email, 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/nova/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertUnprocessable();

        $failed = AuditLog::where('action', 'login_failed')->orderBy('id')->get();

        $this->assertCount(2, $failed);
        $this->assertSame([$member->id, null], $failed->pluck('resource_id')->all());
        $this->assertNull($failed[0]->user_id);
        $this->assertStringNotContainsString('nobody@example.test', (string) json_encode($failed->toArray()));

        foreach (range(1, 4) as $attempt) {
            $this->postJson('/nova/login', ['email' => $member->email, 'password' => 'wrong']);
        }

        $this->assertSame(1, AuditLog::where('action', 'login_locked_out')->count());
    }

    public function test_one_account_is_locked_after_ten_failures_from_different_addresses(): void
    {
        $member = $this->member();

        foreach (range(1, 10) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$attempt}"])
                ->postJson('/nova/login', ['email' => strtoupper($member->email), 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
            ->postJson('/nova/login', ['email' => $member->email, 'password' => 'password'])
            ->assertStatus(429);

        // Another account from that address is not affected.
        $this->postJson('/nova/login', ['email' => $this->member()->email, 'password' => 'password'])->assertOk();
    }

    public function test_passwords_need_twelve_characters(): void
    {
        $rule = Password::default();

        $this->assertTrue(validator(['password' => 'eleven-char'], ['password' => $rule])->fails());
        $this->assertFalse(validator(['password' => 'twelve-chars'], ['password' => $rule])->fails());
    }

    public function test_production_refuses_weak_session_and_database_settings(): void
    {
        config(['session.secure' => null, 'session.encrypt' => false, 'session.lifetime' => 120]);

        // Outside production nothing is touched.
        ProductionSafeguards::apply($this->app);
        $this->assertSame([null, false, 120], [config('session.secure'), config('session.encrypt'), config('session.lifetime')]);

        $this->app->detectEnvironment(fn () => 'production');
        ProductionSafeguards::apply($this->app);

        $this->assertSame([true, true, 15], [config('session.secure'), config('session.encrypt'), config('session.lifetime')]);

        // A shorter timeout set by the platform is kept.
        config(['session.lifetime' => 10]);
        ProductionSafeguards::apply($this->app);
        $this->assertSame(10, config('session.lifetime'));

        $this->assertFalse(ProductionSafeguards::usesVerifiedTls([]));

        if (extension_loaded('pdo_mysql')) {
            $this->assertFalse(ProductionSafeguards::usesVerifiedTls([Mysql::ATTR_SSL_CA => '/etc/ssl/certs/mysql-ca.pem']));
            $this->assertTrue(ProductionSafeguards::usesVerifiedTls([Mysql::ATTR_SSL_CA => '/etc/ssl/certs/mysql-ca.pem', Mysql::ATTR_SSL_VERIFY_SERVER_CERT => true]));
        }
    }

    public function test_temporary_uploads_older_than_an_hour_are_deleted(): void
    {
        Storage::fake('local');
        config(['livewire.temporary_file_upload.disk' => 'local']);

        Storage::disk('local')->put('livewire-tmp/old.pdf', 'x');
        Storage::disk('local')->put('livewire-tmp/new.pdf', 'x');
        touch(Storage::disk('local')->path('livewire-tmp/old.pdf'), time() - 2 * 3600);

        $this->artisan('app:prune-temporary-uploads')->assertSuccessful();

        Storage::disk('local')->assertMissing('livewire-tmp/old.pdf');
        Storage::disk('local')->assertExists('livewire-tmp/new.pdf');
    }
}
