<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * platform_settings: platform-wide settings (outgoing mail through SMTP2GO, Google reCAPTCHA,
 *                    who is told about sign-ups). Secrets are stored encrypted.
 * signup_requests:   free-trial sign-ups and demo requests from the TTMed website, waiting for
 *                    a platform admin. Approving a trial creates the medical centre.
 */
return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        $s = Schema::connection('platform');

        $s->create('platform_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key', 100)->unique();
            $t->text('value')->nullable();
            $t->string('type', 20)->default('string'); // string, integer, boolean, encrypted
            $t->timestamps();
        });

        $s->create('signup_requests', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('type', 10);                       // trial, demo
            $t->string('status', 20)->default('new');     // new, contacted, approved, rejected, spam
            $t->string('contact_name', 150);
            $t->string('email', 150)->index();
            $t->string('phone', 30)->nullable();
            $t->string('job_title', 100)->nullable();
            $t->string('centre_name', 150);
            $t->string('centre_type', 50)->nullable();
            $t->string('subdomain', 20)->nullable();      // the web address they asked for
            $t->unsignedSmallInteger('doctors')->nullable();
            $t->unsignedSmallInteger('branches')->nullable();
            $t->string('city', 100)->nullable();
            $t->string('current_system', 150)->nullable();
            $t->string('preferred_time', 150)->nullable();
            $t->string('heard_from', 100)->nullable();
            $t->text('message')->nullable();
            $t->decimal('captcha_score', 3, 2)->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->text('admin_notes')->nullable();
            $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $t->foreignId('handled_by')->nullable()->constrained('platform_users')->nullOnDelete();
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'type']);
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('signup_requests');
        Schema::connection('platform')->dropIfExists('platform_settings');
    }
};
