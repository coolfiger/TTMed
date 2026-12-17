<?php

use App\Clinical\Icd10Catalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Load the full ICD-10-CM list (about 74,700 billable codes) so code searches use the centre's
 * own database. Adds a dot-free copy of each code so "E119" and "E11.9" both match, and flags
 * the common primary-care codes so they are listed first.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        if (!$s->hasColumn('icd10_codes', 'code_compact')) {
            $s->table('icd10_codes', function (Blueprint $t) {
                $t->string('code_compact', 10)->nullable()->after('code')->index();
            });
        }
        if (!$s->hasColumn('icd10_codes', 'is_common')) {
            $s->table('icd10_codes', fn (Blueprint $t) => $t->boolean('is_common')->default(false)->after('is_active'));
        }
        // The automated test suite loads the list in its own test, not for every test.
        if (app()->runningUnitTests()) return;
        Icd10Catalogue::import();
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('icd10_codes', function (Blueprint $t) {
            $t->dropIndex(['code_compact']);
            $t->dropColumn(['code_compact', 'is_common']);
        });
    }
};
