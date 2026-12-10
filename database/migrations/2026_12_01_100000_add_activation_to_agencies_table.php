<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agencies staff create in Nova start without a Stripe subscription. Their principal activates them
 * from /member/agency/activate (App\Livewire\Member\ActivateAgency): the payment in progress and what
 * it pays for (the people, the quote, the consents) wait here, encrypted, until the agency is
 * activated (App\Services\Agencies\AgencyEnrollment::activate); then it is cleared.
 * activation_invited_at: when staff last sent the principal the activation email (Nova).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->text('activation')->nullable();
            $table->timestamp('activation_invited_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropColumn(['activation', 'activation_invited_at']);
        });
    }
};
