<?php

namespace App\Livewire\Member;

use App\Member\ActivityFeed;
use App\Member\Announcements;
use App\Member\DocumentList;
use App\Member\Overview;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Tabs of the member dashboard: Overview, Benefits (once the catalogue is configured; the
 * Overview points to it and the menu has an item for it), Documents and Activity. Only the tab and the document
 * filter travel to the browser; everything else is read for the signed-in member on each
 * render (no member data in public properties). The tabs are links too, so they work without
 * JavaScript (?tab=, ?filter=).
 */
class Dashboard extends Component
{
    #[Url]
    public string $tab = 'overview';

    #[Url]
    public string $filter = 'all';

    /**
     * @return array<string, string>
     */
    public static function tabs(): array
    {
        return array_filter([
            'overview' => 'Overview',
            'benefits' => self::benefits() !== [] ? 'Benefits' : null,
            'documents' => 'Documents',
            'activity' => 'Activity',
        ]);
    }

    /**
     * The benefit cards shown (member_area.benefits without the hidden ones), in their order.
     *
     * @return list<array<string, mixed>>
     */
    public static function benefits(): array
    {
        return array_values(array_filter(
            (array) config('portal.member_area.benefits'),
            fn (array $benefit) => ! ($benefit['hidden'] ?? false),
        ));
    }

    public function mount(): void
    {
        $this->normalize();
    }

    public function show(string $tab): void
    {
        $this->tab = $tab;
        $this->normalize();
    }

    public function filterBy(string $filter): void
    {
        $this->filter = $filter;
        $this->normalize();
    }

    private function normalize(): void
    {
        $this->tab = array_key_exists($this->tab, self::tabs()) ? $this->tab : 'overview';
        $this->filter = array_key_exists($this->filter, DocumentList::FILTERS) ? $this->filter : 'all';
    }

    public function render(): View
    {
        $this->normalize();
        $user = auth()->user();
        $overview = Overview::for($user);

        return view('livewire.member.dashboard', [
            'tabs' => self::tabs(),
            'overview' => $overview,
            'membership' => $this->tab === 'overview' ? $overview->membership() : null,
            'license' => $this->tab === 'overview' ? $overview->license() : null,
            'certificate' => $this->tab === 'overview' ? $overview->certificate() : null,
            'timeline' => $this->tab === 'overview' ? $overview->timeline() : null,
            'recent' => $this->tab === 'overview' ? DocumentList::recent($user) : collect(),
            'documents' => $this->tab === 'documents' ? DocumentList::for($user, $this->filter) : collect(),
            'activity' => $this->tab === 'activity' ? ActivityFeed::for($user) : collect(),
            'benefits' => self::benefits(),
            'announcements' => $this->tab === 'overview' ? Announcements::current() : collect(),
        ]);
    }
}
