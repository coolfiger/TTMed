<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every supplier gets a permanent, system-generated number (SUP-00001, …).
 * Each centre has its own database, so numbering is per centre and never shared.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        $s->dropIfExists('number_sequences');
        $s->create('number_sequences', function (Blueprint $t) {
            $t->id();
            $t->string('name', 30)->unique('number_seq_name_unique');
            $t->unsignedInteger('last_number')->default(0);
            $t->timestamps();
        });

        if (!$s->hasColumn('inventory_suppliers', 'supplier_number')) {
            $s->table('inventory_suppliers', function (Blueprint $t) {
                $t->string('supplier_number', 20)->nullable()->unique('inv_supplier_number_unique');
            });
        }

        // Number existing suppliers in the order they were added.
        $db = DB::connection('tenant');
        $prefix = $db->table('centre_settings')->where('key', 'purchasing.supplier_prefix')->value('value') ?: 'SUP';
        $n = 0;
        foreach ($db->table('inventory_suppliers')->whereNull('supplier_number')->orderBy('id')->pluck('id') as $id) {
            $n++;
            $db->table('inventory_suppliers')->where('id', $id)->update(['supplier_number' => $prefix . '-' . str_pad((string) $n, 5, '0', STR_PAD_LEFT)]);
        }
        $db->table('number_sequences')->insert(['name' => 'supplier', 'last_number' => $n, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        if ($s->hasColumn('inventory_suppliers', 'supplier_number')) {
            $s->table('inventory_suppliers', function (Blueprint $t) {
                $t->dropUnique('inv_supplier_number_unique');
                $t->dropColumn('supplier_number');
            });
        }
        $s->dropIfExists('number_sequences');
    }
};
