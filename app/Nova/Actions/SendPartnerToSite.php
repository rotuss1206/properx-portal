<?php

namespace App\Nova\Actions;

use App\Models\PartnerCode;
use App\Partner\PartnerPagePublisher;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;

/**
 * Staff send a partner to properx.org (App\Partner\PartnerPagePublisher): it arrives there as
 * "Pending Review" and is approved in WordPress, which publishes its page. Run again later, the
 * action reads the partner's status there. One partner at a time, from its detail page.
 */
class SendPartnerToSite extends Action
{
    public $name = 'Send to properx.org';

    public $confirmText = 'Send this partner to properx.org for review? Its name, code, website and logo go to WordPress, where someone approves it before the page is published. If it is already there, only its status is read.';

    public $confirmButtonText = 'Send';

    /**
     * @param  Collection<int, PartnerCode>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $partner = $models->first();

        if ($partner === null) {
            return Action::danger('Choose a partner code first.');
        }

        $result = app(PartnerPagePublisher::class)->send($partner);

        return $result['ok'] ? Action::message($result['message']) : Action::danger($result['message']);
    }

    public function uriKey(): string
    {
        return 'send-partner-to-site';
    }
}
