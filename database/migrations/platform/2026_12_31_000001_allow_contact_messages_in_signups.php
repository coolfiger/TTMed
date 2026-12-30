<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Contact-form messages from the website are stored with sign-ups; they may not name a centre. */
return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        Schema::connection('platform')->table('signup_requests', function (Blueprint $t) {
            $t->string('centre_name', 150)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Left nullable: contact messages without a centre name may exist.
    }
};
