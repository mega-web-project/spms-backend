<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requests are sent without signing in, so they carry the person's own name and email.
 * Chits that logistics issues itself still have requested_by, the account that issued them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('requested_by')->nullable()->change();
            $table->string('requester_name')->nullable();
            $table->string('requester_email')->nullable();
        });
    }

    /** Only works while every chit still has an account: the others have nobody to give them to. */
    public function down(): void
    {
        Schema::table('vehicle_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('requested_by')->nullable(false)->change();
            $table->dropColumn(['requester_name', 'requester_email']);
        });
    }
};
