<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('vital_signs', function (Blueprint $table) {
            $table->decimal('head_circumference_cm', 5, 1)->nullable()->after('bmi');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('vital_signs', function (Blueprint $table) {
            $table->dropColumn('head_circumference_cm');
        });
    }
};
