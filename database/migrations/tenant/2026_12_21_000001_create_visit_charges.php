<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Visit charges: what doctors and nurses give or do during a visit, captured as it happens
 * and carried onto the bill.
 *
 *  - services.kind / unit_label: what sort of price-list item it is ("IV additive", "per ampoule").
 *  - service_addons: items that go with another, e.g. IV therapy → fluids, vitamins, painkillers,
 *    cannula and giving set (auto_add ones are added with the parent automatically).
 *  - encounter_charges: the visit's charge sheet. Add-ons point at their parent charge.
 *  - invoice_items.encounter_charge_id: which charge a bill line came from.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');

        if (!$s->hasColumn('services', 'kind')) {
            $s->table('services', function (Blueprint $t) {
                $t->string('kind', 30)->default('other')->after('category_id')->index();
                $t->string('unit_label', 40)->nullable()->after('kind');
            });
            $db = DB::connection('tenant');
            foreach (['CONS' => 'consultation', 'PROC' => 'procedure', 'LAB' => 'lab', 'IMG' => 'imaging', 'CERT' => 'certificate'] as $prefix => $kind) {
                $db->table('services')->where('code', 'like', $prefix . '-%')->update(['kind' => $kind]);
            }
        }

        if (!$s->hasTable('service_addons')) {
            $s->create('service_addons', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('service_id')->index();
                $t->unsignedBigInteger('addon_service_id');
                $t->unsignedSmallInteger('default_quantity')->default(1);
                $t->boolean('auto_add')->default(false);
                $t->unsignedSmallInteger('sort_order')->default(0);
                $t->timestamps();
                $t->unique(['service_id', 'addon_service_id']);
                $t->foreign('service_id')->references('id')->on('services')->cascadeOnDelete();
                $t->foreign('addon_service_id')->references('id')->on('services')->cascadeOnDelete();
            });
        }

        if (!$s->hasTable('encounter_charges')) {
            $s->create('encounter_charges', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('encounter_id')->index();
                $t->unsignedBigInteger('patient_id')->index();
                $t->unsignedBigInteger('service_id')->nullable();
                $t->unsignedBigInteger('parent_id')->nullable()->index();
                $t->string('description', 255);
                $t->unsignedInteger('quantity')->default(1);
                $t->integer('unit_price');                 // cents, copied from the price list when added
                $t->decimal('tax_rate', 5, 2)->default(0);
                $t->string('source', 30)->default('manual'); // doctor, nurse, procedure, observation, billing
                $t->string('source_type', 60)->nullable();   // e.g. nursing_procedure
                $t->unsignedBigInteger('source_id')->nullable();
                $t->string('status', 20)->default('pending')->index(); // pending, billed, void
                $t->unsignedBigInteger('invoice_id')->nullable()->index();
                $t->unsignedBigInteger('invoice_item_id')->nullable();
                $t->string('notes', 255)->nullable();
                $t->unsignedBigInteger('added_by')->nullable();
                $t->unsignedBigInteger('voided_by')->nullable();
                $t->timestamp('voided_at')->nullable();
                $t->string('void_reason', 255)->nullable();
                $t->timestamps();
                $t->index(['source_type', 'source_id']);
                $t->foreign('patient_id')->references('id')->on('patients')->cascadeOnDelete();
            });
        }

        if (!$s->hasColumn('invoice_items', 'encounter_charge_id')) {
            $s->table('invoice_items', fn (Blueprint $t) => $t->unsignedBigInteger('encounter_charge_id')->nullable()->after('service_id')->index());
        }
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->table('invoice_items', function (Blueprint $t) { $t->dropIndex(['encounter_charge_id']); $t->dropColumn('encounter_charge_id'); });
        $s->dropIfExists('encounter_charges');
        $s->dropIfExists('service_addons');
        $s->table('services', function (Blueprint $t) { $t->dropIndex(['kind']); $t->dropColumn(['kind', 'unit_label']); });
    }
};
