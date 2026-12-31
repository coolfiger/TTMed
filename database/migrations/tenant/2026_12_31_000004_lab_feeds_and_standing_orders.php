<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Labs stage 3: each outside lab can send results straight into TTMed over its own signed feed
 * (every message is logged), and standing orders repeat a set of tests on a schedule.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        $s->table('lab_partners', function (Blueprint $t) {
            $t->boolean('feed_enabled')->default(false);
            $t->string('feed_format', 10)->default('hl7_v2');   // hl7_v2, fhir_r4
            $t->text('feed_secret')->nullable();                 // encrypted
            $t->timestamp('last_received_at')->nullable();
            $t->string('last_feed_error', 255)->nullable();
        });

        $s->create('lab_inbound_messages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('partner_id')->nullable()->index();
            $t->string('format', 10);
            $t->string('status', 12);                 // matched, unmatched, rejected, error
            $t->unsignedBigInteger('lab_order_id')->nullable()->index();
            $t->string('order_reference', 60)->nullable();
            $t->unsignedSmallInteger('results_count')->default(0);
            $t->string('error', 500)->nullable();
            $t->longText('raw')->nullable();          // kept so an unmatched message can be matched by hand
            $t->unsignedBigInteger('matched_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        $s->create('lab_standing_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('patient_id')->index();
            $t->unsignedBigInteger('ordered_by')->nullable();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->json('test_ids');
            $t->json('panel_ids');
            $t->unsignedSmallInteger('every');        // 3
            $t->string('unit', 6);                     // week, month
            $t->date('next_due')->index();
            $t->unsignedSmallInteger('remaining')->nullable();   // null = until stopped
            $t->string('status', 10)->default('active');         // active, paused, ended
            $t->text('clinical_notes')->nullable();
            $t->text('patient_instructions')->nullable();
            $t->unsignedBigInteger('last_order_id')->nullable();
            $t->timestamps();
        });

        $s->table('lab_orders', function (Blueprint $t) {
            $t->unsignedBigInteger('standing_order_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->table('lab_orders', function (Blueprint $t) {
            $t->dropIndex(['standing_order_id']);
            $t->dropColumn('standing_order_id');
        });
        $s->dropIfExists('lab_standing_orders');
        $s->dropIfExists('lab_inbound_messages');
        $s->table('lab_partners', fn (Blueprint $t) => $t->dropColumn(['feed_enabled', 'feed_format', 'feed_secret', 'last_received_at', 'last_feed_error']));
    }
};
