<?php

namespace Tests\Feature\Nova;

use App\Enums\Role;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * Nova draws a list's row checkboxes only while the action counts of its actions request are above
 * zero, and it used to count only the actions left for the ticked rows: on a list with nothing but
 * one-row actions the checkbox column vanished at the second tick. "Enable account" also runs on
 * several ticked accounts; "Disable account" stays one account at a time.
 */
class ListSelectionTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
    }

    /**
     * @param  list<int>  $selected
     */
    private function actions(array $selected): TestResponse
    {
        $query = http_build_query(['display' => 'index', 'resources' => $selected]);

        return $this->actingAs($this->staff(Role::ExecutiveDirector))
            ->getJson('/nova-api/members/actions?'.$query)
            ->assertOk();
    }

    public function test_the_counts_that_keep_the_checkboxes_do_not_depend_on_the_selection(): void
    {
        $members = [$this->member()->id, $this->member()->id, $this->member()->id];

        $none = $this->actions([]);
        $this->assertGreaterThan(0, $none->json('counts.sole') + $none->json('counts.resource'));

        foreach ([1, 2, 3] as $ticked) {
            $this->assertSame(
                $none->json('counts'),
                $this->actions(array_slice($members, 0, $ticked))->json('counts'),
                "Counts changed with {$ticked} rows ticked.",
            );
        }
    }

    public function test_accounts_are_disabled_one_at_a_time_and_enabled_together(): void
    {
        $members = [$this->member(), $this->member(), $this->member()];
        $ids = array_map(fn ($member) => $member->id, $members);

        // One row: every account action that fits it. Several: no disabling.
        $this->assertEqualsCanonicalizing(['resend-activation-email', 'disable-account', 'reset-two-factor'], $this->actions([$ids[0]])->json('actions.*.uriKey'));
        $this->assertSame(['resend-activation-email', 'reset-two-factor'], $this->actions($ids)->json('actions.*.uriKey'));

        $director = $this->staff(Role::ExecutiveDirector);
        $run = fn (string $action, array $selected) => $this->actingAs($director)
            ->postJson("/nova-api/members/action?action={$action}", ['resources' => $selected])
            ->assertOk();

        foreach ($ids as $id) {
            $run('disable-account', [$id]);
        }

        $this->assertSame(3, AuditLog::where('action', 'account_disabled')->count());
        $this->assertSame(['resend-activation-email', 'enable-account', 'reset-two-factor'], $this->actions($ids)->json('actions.*.uriKey'));
        $this->assertStringContainsString('selected people', $this->actions($ids)->json('actions.1.confirmText'));

        // A mix of disabled and allowed accounts: enabling does not fit them all.
        $run('enable-account', [$ids[0]]);
        $this->assertSame(['resend-activation-email', 'reset-two-factor'], $this->actions($ids)->json('actions.*.uriKey'));

        $run('enable-account', [$ids[1], $ids[2]])->assertJsonPath('message', '2 accounts can sign in again.');
        $this->assertFalse($members[2]->fresh()->isDisabled());
        $this->assertSame(3, AuditLog::where('action', 'account_enabled')->count());
    }
}
