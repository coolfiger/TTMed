<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The lab module: each test and panel gets a price (through the price list), says whether it
 * is done in the centre or sent to an outside lab, and can be scheduled for a later date.
 * Outside labs the centre uses are kept in lab_partners. Loads the default T&T test list.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');

        $s->create('lab_partners', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('phone', 30)->nullable();
            $t->string('email', 150)->nullable();
            $t->string('address', 255)->nullable();
            $t->string('account_number', 50)->nullable();
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        foreach (['lab_tests', 'lab_panels'] as $table) {
            $s->table($table, function (Blueprint $t) use ($table) {
                $t->unsignedBigInteger('service_id')->nullable()->index();     // price-list item = the price
                $t->string('performed_by', 10)->default('external');           // in_house, external
                $t->unsignedBigInteger('partner_id')->nullable();              // usual outside lab
                $t->boolean('fasting')->default(false);
                if ($table === 'lab_tests') {
                    $t->unsignedSmallInteger('turnaround_hours')->nullable();
                    $t->text('patient_prep')->nullable();
                }
            });
        }

        $s->table('lab_orders', function (Blueprint $t) {
            $t->date('scheduled_for')->nullable()->index();   // null = collect at this visit
            $t->boolean('fasting')->default(false);
            $t->text('patient_instructions')->nullable();
            $t->unsignedBigInteger('partner_id')->nullable();
            $t->unsignedBigInteger('sent_by')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();  // lab-only bill when there was no visit
            $t->timestamp('cancelled_at')->nullable();
            $t->unsignedBigInteger('cancelled_by')->nullable();
            $t->string('cancel_reason', 255)->nullable();
        });

        $s->table('lab_order_items', function (Blueprint $t) {
            $t->unsignedBigInteger('service_id')->nullable();
            $t->string('performed_by', 10)->default('external');
            $t->unsignedBigInteger('partner_id')->nullable();
            $t->unsignedBigInteger('charge_id')->nullable();
            $t->unsignedBigInteger('invoice_item_id')->nullable();
        });

        \App\Labs\LabCatalogueInstaller::install();

        // Nurses can order and collect; doctors collect; admins and managers run the test list and prices.
        $db = DB::connection('tenant');
        if ($s->hasTable('permissions')) {
            $perms = [
                'lab.orders.create' => ['laboratory', 'Create lab orders', ['tenant.nurse']],
                'lab.specimens.collect' => ['laboratory', 'Collect specimens and send to the lab', ['tenant.admin', 'tenant.doctor', 'tenant.nurse', 'tenant.manager']],
                'lab.catalogue.manage' => ['laboratory', 'Manage lab tests, prices and outside labs', ['tenant.admin', 'tenant.manager']],
            ];
            foreach ($perms as $slug => [$module, $name, $roles]) {
                $id = $db->table('permissions')->where('slug', $slug)->value('id')
                    ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'module' => $module, 'name' => $name]);
                foreach ($db->table('roles')->whereIn('slug', $roles)->pluck('id') as $roleId) {
                    $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
                }
            }
        }
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->table('lab_order_items', fn (Blueprint $t) => $t->dropColumn(['service_id', 'performed_by', 'partner_id', 'charge_id', 'invoice_item_id']));
        $s->table('lab_orders', function (Blueprint $t) {
            $t->dropIndex(['scheduled_for']);
            $t->dropColumn(['scheduled_for', 'fasting', 'patient_instructions', 'partner_id', 'sent_by', 'invoice_id', 'cancelled_at', 'cancelled_by', 'cancel_reason']);
        });
        foreach (['lab_tests', 'lab_panels'] as $table) {
            $s->table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex(['service_id']);
                $t->dropColumn(array_merge(['service_id', 'performed_by', 'partner_id', 'fasting'], $table === 'lab_tests' ? ['turnaround_hours', 'patient_prep'] : []));
            });
        }
        $s->dropIfExists('lab_partners');
    }
};
