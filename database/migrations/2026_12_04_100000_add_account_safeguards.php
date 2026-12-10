<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accountability (HIPAA 164.308(a)(3)(ii)(C), 164.312(b)):
 * - users.disabled_at: an account is switched off, not deleted, so its history keeps its owner.
 * - audit_logs.actor_id: who acted, kept when the account is deleted (user_id is set to null then).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('disabled_at')->nullable();
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            // Not a foreign key on purpose: the number stays after the account is gone.
            $table->unsignedBigInteger('actor_id')->nullable()->index();
        });

        DB::table('audit_logs')->whereNotNull('user_id')->update(['actor_id' => DB::raw('user_id')]);
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['actor_id']);
            $table->dropColumn('actor_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('disabled_at');
        });
    }
};
