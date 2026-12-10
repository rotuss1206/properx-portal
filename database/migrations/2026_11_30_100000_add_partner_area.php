<?php

use App\Models\MemberProfile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Partner area (/partner): the partner's contact details and logo, partner logins (users of one
 * partner code), the partner an individual member came through (until now only in the audit log
 * of the intake), the opt-ins properx.org or SmartMode CRM report and the group health enrollments
 * my-benefits.net reports. Additive only (expand).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_codes', function (Blueprint $table) {
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('website')->nullable();
            // A UUID name on the documents disk; the original file name is not kept.
            $table->string('logo_path')->nullable();
            // The partner's record on properx.org (ProPerX Partner Pages plugin), once staff sent it there.
            $table->unsignedBigInteger('site_post_id')->nullable();
            $table->string('site_status', 20)->nullable();
            $table->timestamp('site_synced_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            // Partner logins only: the partner whose results this person sees.
            $table->foreignId('partner_code_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('member_profiles', function (Blueprint $table) {
            // The partner an individual member applied through; the first one stays.
            $table->foreignId('partner_code_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('partner_credited_at')->nullable();
        });

        Schema::create('partner_opt_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_code_id')->constrained()->cascadeOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            // Blind index of the email: matches an opt-in to the member it became. The address
            // itself stays on properx.org.
            $table->string('email_index', 64);
            $table->timestamp('opted_in_at')->index();
            $table->string('entry_id', 20)->nullable();
            $table->timestamps();

            $table->unique(['partner_code_id', 'email_index']);
        });

        Schema::create('benefit_enrollments', function (Blueprint $table) {
            $table->id();
            // "health" for now (my-benefits.net's group health enrollment form).
            $table->string('benefit', 20);
            // Blind index of the email, the same one as partner_opt_ins: matches an enrollment to a
            // member. Nothing else about the enrollment leaves my-benefits.net.
            $table->string('email_index', 64);
            $table->timestamp('enrolled_at')->index();
            $table->string('entry_id', 20)->nullable();
            $table->timestamps();

            $table->unique(['benefit', 'email_index']);
        });

        $this->creditMembersFromAuditLog();
    }

    public function down(): void
    {
        Schema::dropIfExists('benefit_enrollments');
        Schema::dropIfExists('partner_opt_ins');

        Schema::table('member_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_code_id');
            $table->dropColumn('partner_credited_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_code_id');
        });

        Schema::table('partner_codes', function (Blueprint $table) {
            $table->dropColumn(['contact_name', 'contact_email', 'contact_phone', 'website', 'logo_path', 'site_post_id', 'site_status', 'site_synced_at']);
        });
    }

    /**
     * Applications received so far kept their partner code in the intake's audit entry only.
     * The oldest entry of a member wins; codes that match no partner are left alone.
     */
    private function creditMembersFromAuditLog(): void
    {
        $partners = DB::table('partner_codes')->pluck('id', 'code')
            ->mapWithKeys(fn ($id, $code) => [strtoupper((string) $code) => $id]);

        if ($partners->isEmpty()) {
            return;
        }

        DB::table('audit_logs')
            ->whereIn('action', ['member_intake_created', 'member_intake_linked'])
            ->where('resource_type', (new MemberProfile)->getMorphClass())
            ->whereNotNull('resource_id')
            ->whereNotNull('details')
            ->orderBy('id')
            ->each(function (object $entry) use ($partners) {
                $details = json_decode((string) $entry->details, true);
                $code = strtoupper(trim((string) ($details['partner_code'] ?? '')));

                if ($code === '' || ! $partners->has($code)) {
                    return;
                }

                DB::table('member_profiles')
                    ->where('id', $entry->resource_id)
                    ->whereNull('partner_code_id')
                    ->update(['partner_code_id' => $partners[$code], 'partner_credited_at' => $entry->created_at]);
            });
    }
};
