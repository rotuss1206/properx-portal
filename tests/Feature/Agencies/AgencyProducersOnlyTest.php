<?php

namespace Tests\Feature\Agencies;

use App\Enums\PersonType;
use App\Enums\Role;
use App\Livewire\AgencyRegistration\PeopleForm;
use App\Livewire\AgencyRegistration\Wizard;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\AgencyActivationInvite;
use App\Services\Agencies\AgencyRosterChanges;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * While the trust does not cover W2 employees (config agency.employees_enabled off, the default),
 * agencies can add licensed producers only: in the wizard (both looks), by CSV, and by staff's
 * "Move to agency". The other agency tests run with employees on (phpunit.xml).
 */
class AgencyProducersOnlyTest extends TestCase
{
    use CreatesPortalUsers;
    use RefreshDatabase;

    private const AGENCY = [
        'legal_name' => 'Lone Star Benefits Group LLC',
        'agency_type' => 'health_and_life',
        'fein' => '74-1234567',
        'legal_address' => ['line1' => '400 Congress Ave', 'line2' => '', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701'],
        'phone' => '(512) 555-0142',
        'billing_email' => 'billing@lonestarbenefits.example',
    ];

    private const PRINCIPAL = [
        'first_name' => 'Dana',
        'last_name' => 'Whitfield',
        'title' => 'owner',
        'email' => 'dana@lonestarbenefits.example',
        'mobile_phone' => '512-555-0199',
        'npn' => '18273645',
        'license_state' => 'TX',
        'license_number' => 'TX-1001',
        'license_types' => ['Life', 'Health'],
        'authority_confirmed' => true,
    ];

    /** A producer as typed in the form: no person type chosen, since there is no chooser. */
    private const PRODUCER = ['first_name' => 'Marcus', 'last_name' => 'Reyes', 'email' => 'marcus@lonestarbenefits.example', 'npn' => '20304050', 'license_state' => 'TX', 'license_number' => 'TX-2002', 'license_types' => ['Life']];

    private const EMPLOYEE = ['type' => 'agency_employee', 'first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@lonestarbenefits.example'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['agency.employees_enabled' => false, 'agency.require_license_copy' => false, 'portal.registration.enabled' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'America/New_York'));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function fill(Testable $wizard, string $form, array $values): Testable
    {
        foreach ($values as $key => $value) {
            $wizard->set("{$form}.{$key}", $value);
        }

        return $wizard;
    }

    private function peopleScreen(bool $v2): Testable
    {
        config(['portal.registration.wizard_v2' => $v2]);
        session()->forget(Wizard::SESSION_KEY);

        $wizard = Livewire::test(Wizard::class)
            ->set('membership.type', 'agency')->call('next')
            ->set('tier.tier', 'agency_2to9')->call('next');
        $this->fill($wizard, 'agency', self::AGENCY)->call('next');
        $this->fill($wizard, 'principal', self::PRINCIPAL)->call('next');

        return $wizard->assertHasNoErrors()->assertSet('step', 5);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function looks(): array
    {
        return ['current look' => [false], 'new look (V2)' => [true]];
    }

    public function test_employees_are_off_unless_switched_on(): void
    {
        $this->assertSame([PersonType::LicensedProducer], PersonType::offered());
        $this->assertSame(['licensed_producer' => 'Licensed producer'], PersonType::options());

        config(['agency.employees_enabled' => true]);
        $this->assertSame(PersonType::cases(), PersonType::offered());
    }

    #[DataProvider('looks')]
    public function test_the_people_screen_offers_licensed_producers_only(bool $v2): void
    {
        $wizard = $this->peopleScreen($v2);

        if ($v2) {
            // The new look shows the form after "Add person".
            $wizard->call('openPersonForm');
        }

        $wizard
            ->assertDontSee('Agency employee')
            ->assertDontSee('W2')
            // No person-type chooser (the V2 roster still has its "Person type" column).
            ->assertDontSee('name="people-entry-type"', false)
            ->assertSee('Add another licensed producer')
            // The license fields show at once: a producer is the only kind of person.
            ->assertSee('Resident license state');
    }

    #[DataProvider('looks')]
    public function test_a_producer_is_added_without_choosing_a_type(bool $v2): void
    {
        $wizard = $this->peopleScreen($v2);

        $this->fill($wizard, 'people.entry', self::PRODUCER)->call('savePerson')
            ->assertHasNoErrors()
            ->assertSet('people.rows.0.type', 'licensed_producer')
            ->assertSet('people.rows.0.email', 'marcus@lonestarbenefits.example')
            ->assertSet('people.entry.type', 'licensed_producer')
            ->call('next')
            ->assertSet('step', 6)
            ->assertDontSee('agency employee');
    }

    #[DataProvider('looks')]
    public function test_an_agency_employee_is_refused(bool $v2): void
    {
        $wizard = $this->peopleScreen($v2);

        $this->fill($wizard, 'people.entry', self::EMPLOYEE)->call('savePerson')
            ->assertHasErrors(['people.entry.type'])
            ->assertSee(PeopleForm::ONLY_PRODUCERS)
            ->assertSet('people.rows', []);
    }

    public function test_an_employee_left_in_an_earlier_draft_stops_the_screen(): void
    {
        $wizard = $this->peopleScreen(false)
            ->set('people.rows', [PeopleForm::tidy(self::EMPLOYEE)])
            ->call('next');

        $wizard->assertSet('step', 5)->assertHasErrors(['people.rows.0.type']);
    }

    public function test_employee_rows_of_a_spreadsheet_wait_to_be_fixed(): void
    {
        $csv = "type,first_name,last_name,email,npn,state,license_number,license_type\r\n"
            ."producer,Marcus,Reyes,marcus@lonestarbenefits.example,20304050,TX,TX-2002,Life\r\n"
            ."employee,Priya,Nair,priya@lonestarbenefits.example,,,,\r\n";

        $this->peopleScreen(false)->call('importPeople', 'people.csv', $csv)
            ->assertCount('people.rows', 1)
            ->assertSet('people.rows.0.email', 'marcus@lonestarbenefits.example')
            ->assertSet('people.problems.0.line', 3)
            ->assertSet('people.problems.0.errors.type', PeopleForm::ONLY_PRODUCERS);
    }

    public function test_the_template_has_no_employee_sample(): void
    {
        $this->assertSame(
            "\xEF\xBB\xBFtype,first_name,last_name,email,npn,state,license_number,license_type\r\n"
            ."licensed_producer,Jordan,Lee,jordan.lee@youragency.com,12345678,TX,TX-1234567,Life; Health\r\n",
            $this->get(route('join.agency.people-template'))->assertOk()->getContent(),
        );
    }

    public function test_staff_cannot_move_a_member_in_as_an_agency_employee(): void
    {
        $this->seedRoles();
        $person = MemberProfile::factory()->active()->for(User::factory()->create()->assignRole(Role::Member->value))->create(['license_state' => 'TX']);

        $this->assertSame('Only licensed producers can be added to an agency at this time.', AgencyRosterChanges::moveProblem($person, PersonType::AgencyEmployee));
        $this->assertNull(AgencyRosterChanges::moveProblem($person, PersonType::LicensedProducer));
    }

    public function test_the_activation_email_asks_for_licensed_producers_only(): void
    {
        $html = (string) (new AgencyActivationInvite('Dana', 'Lone Star Benefits LLC'))->toMail(User::factory()->make())->render();

        $this->assertStringContainsString('(licensed producers; at least one more person)', $html);
        $this->assertStringNotContainsString('employee', $html);
    }
}
