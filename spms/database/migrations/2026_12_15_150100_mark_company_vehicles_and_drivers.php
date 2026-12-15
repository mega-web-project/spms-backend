<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Both tables also hold suppliers' vehicles and drivers that came through the gate.
 * Only the marked ones can be sent out on a company trip.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->boolean('is_company_vehicle')->default(false);
        });

        Schema::table('drivers', function (Blueprint $table) {
            $table->boolean('is_company_driver')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn('is_company_vehicle');
        });

        Schema::table('drivers', function (Blueprint $table) {
            $table->dropColumn('is_company_driver');
        });
    }
};
