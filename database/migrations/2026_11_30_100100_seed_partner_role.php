<?php

use App\Services\ReferenceData;
use Illuminate\Database\Migrations\Migration;

/**
 * The Partner role (logins of MGA/FMO partners, /partner) and its permissions
 * (App\Services\ReferenceData: additive and idempotent).
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ReferenceData::class)->seed();
    }

    /**
     * Reference data is never deleted.
     */
    public function down(): void
    {
        //
    }
};
