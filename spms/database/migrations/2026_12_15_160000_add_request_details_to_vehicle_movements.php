<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rest of the logistics department's vehicle request form: Section A, request details,
 * and Section B, passengers. Chits made before this have none of it.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'contact_phone', 'purposes', 'purpose_other', 'trip_type', 'vehicle_type_requested', 'goods_to_carry',
        'driver_type', 'staff_driver_name', 'staff_driver_license', 'staff_driver_phone', 'cost_centre', 'passengers',
    ];

    public function up(): void
    {
        Schema::table('vehicle_movements', function (Blueprint $table) {
            $table->string('contact_phone', 30)->nullable();
            $table->json('purposes')->nullable(); // keys of VehicleMovement::PURPOSES
            $table->string('purpose_other')->nullable();
            $table->string('trip_type', 20)->nullable();
            $table->string('vehicle_type_requested', 20)->nullable();
            $table->string('goods_to_carry', 500)->nullable();
            $table->string('driver_type', 20)->nullable(); // company or staff
            $table->string('staff_driver_name')->nullable();
            $table->string('staff_driver_license', 50)->nullable();
            $table->string('staff_driver_phone', 30)->nullable();
            $table->string('cost_centre', 100)->nullable();
            $table->json('passengers')->nullable(); // name, department, designation, phone
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_movements', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
