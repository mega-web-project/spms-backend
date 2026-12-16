<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What logistics sets for the whole department, and which emails each person wants. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_new_requests')->default(true);
            $table->boolean('email_cancelled_trips')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_new_requests', 'email_cancelled_trips']);
        });
        Schema::dropIfExists('settings');
    }
};
