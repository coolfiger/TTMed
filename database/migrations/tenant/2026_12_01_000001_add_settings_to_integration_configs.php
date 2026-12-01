<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('integration_configs', function (Blueprint $table) {
            $table->json('settings')->nullable()->after('notes');
            // Crypt-encrypted JSON map of secrets (API keys). Never returned to the browser.
            $table->text('secrets_encrypted')->nullable()->after('settings');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('integration_configs', function (Blueprint $table) {
            $table->dropColumn(['settings', 'secrets_encrypted']);
        });
    }
};
