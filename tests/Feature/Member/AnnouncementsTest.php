<?php

namespace Tests\Feature\Member;

use App\Enums\Role;
use App\Member\Announcements;
use App\Models\Announcement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * News from ProPerX: staff write announcements in Nova, members read the published ones on their
 * dashboard.
 */
class AnnouncementsTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.member_area.enabled' => true]);
    }

    public function test_members_see_published_announcements_newest_first(): void
    {
        Announcement::factory()->create(['title' => 'Pet insurance is here', 'body' => "Save up to 40%.\nEnroll today.", 'published_at' => now()->subDays(2), 'link_url' => 'https://properx.org/benefits/pet', 'link_label' => 'See the plans']);
        Announcement::factory()->create(['title' => 'Office closed Friday', 'published_at' => now()->subHour()]);

        $this->actingAs($this->member())->get('/member')->assertOk()
            ->assertSeeInOrder(['News from ProPerX', 'Office closed Friday', 'Pet insurance is here'])
            ->assertSee("Save up to 40%.<br />\nEnroll today.", false)
            ->assertSee('href="https://properx.org/benefits/pet" target="_blank" rel="noopener noreferrer">See the plans', false);
    }

    public function test_drafts_scheduled_and_expired_announcements_stay_hidden(): void
    {
        Announcement::factory()->draft()->create(['title' => 'A draft']);
        Announcement::factory()->create(['title' => 'For next week', 'published_at' => now()->addWeek()]);
        Announcement::factory()->create(['title' => 'Last month', 'published_at' => now()->subMonth(), 'expires_at' => now()->subDay()]);

        $this->assertSame([Announcement::DRAFT, Announcement::SCHEDULED, Announcement::EXPIRED], Announcement::query()->orderBy('id')->get()->map->status()->all());

        $this->actingAs($this->member())->get('/member')->assertOk()
            ->assertDontSee('News from ProPerX')
            ->assertDontSee('A draft')
            ->assertDontSee('For next week')
            ->assertDontSee('Last month');

        $this->travel(8)->days();

        $this->actingAs($this->member())->get('/member')->assertSee('For next week');
    }

    public function test_the_text_is_escaped_and_only_an_https_link_is_shown(): void
    {
        Announcement::factory()->create(['title' => 'A <b>bold</b> claim', 'body' => '<script>alert(1)</script>', 'link_url' => 'javascript:alert(1)']);

        $this->actingAs($this->member())->get('/member')->assertOk()
            ->assertSee('A &lt;b&gt;bold&lt;/b&gt; claim', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('javascript:alert(1)', false);

        $this->assertNull(Announcements::current()->first()['url']);
    }

    public function test_only_the_newest_few_are_shown_and_only_recent_ones_are_new(): void
    {
        Announcement::factory()->count(Announcements::SHOWN + 2)->create(['published_at' => now()->subDays(Announcements::NEW_DAYS + 1)]);
        Announcement::factory()->create(['title' => 'Fresh', 'published_at' => now()->subMinute()]);

        $shown = Announcements::current();

        $this->assertCount(Announcements::SHOWN, $shown);
        $this->assertSame('Fresh', $shown->first()['title']);
        $this->assertSame([true, false], [$shown->first()['new'], $shown->last()['new']]);
    }

    public function test_the_membership_coordinator_and_executive_director_manage_announcements(): void
    {
        $announcement = Announcement::factory()->create();

        foreach ([Role::MembershipCoordinator, Role::ExecutiveDirector] as $role) {
            $staff = $this->staff($role);

            $this->assertTrue(Gate::forUser($staff)->check('create', Announcement::class), $role->value);
            $this->assertTrue(Gate::forUser($staff)->check('update', $announcement), $role->value);
            $this->actingAs($staff)->getJson('/nova-api/announcements')->assertOk();
        }

        foreach ([$this->staff(Role::ComplianceSpecialist), $this->member()] as $other) {
            $this->assertFalse(Gate::forUser($other)->check('viewAny', Announcement::class));
            $this->assertFalse(Gate::forUser($other)->check('update', $announcement));
        }

        $this->actingAs($this->staff(Role::ComplianceSpecialist))->getJson('/nova-api/announcements')->assertForbidden();
    }

    public function test_staff_publish_an_announcement_in_nova(): void
    {
        $coordinator = $this->staff(Role::MembershipCoordinator);

        $this->actingAs($coordinator)->postJson('/nova-api/announcements', [
            'title' => 'Group vision opens January 1',
            'body' => 'Enrollment starts on the first.',
            'link_url' => 'http://properx.org/not-https',
        ])->assertStatus(422)->assertJsonValidationErrors('link_url');

        $this->actingAs($coordinator)->postJson('/nova-api/announcements', [
            'title' => 'Group vision opens January 1',
            'body' => 'Enrollment starts on the first.',
            'link_url' => 'https://properx.org/benefits',
            'published_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ])->assertCreated();

        $announcement = Announcement::query()->sole();

        $this->assertSame($coordinator->getKey(), $announcement->created_by_user_id);
        $this->assertSame(Announcement::PUBLISHED, $announcement->status());
        $this->actingAs($this->member())->get('/member')->assertSee('Group vision opens January 1');
    }
}
