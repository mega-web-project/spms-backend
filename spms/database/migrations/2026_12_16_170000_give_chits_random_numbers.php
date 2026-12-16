<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chit numbers used to be worked out from the id, so anyone could guess the next one. They are now random and
 * stored: see VehicleMovement. Chits made before this keep their number, which people have on paper and in emails.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_movements', fn (Blueprint $table) => $table->string('chit_number', 20)->nullable());

        foreach (DB::table('vehicle_movements')->orderBy('id')->pluck('id') as $id) {
            DB::table('vehicle_movements')->where('id', $id)->update([
                'chit_number' => 'VM-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT),
                'updated_at' => DB::raw('updated_at'), // older MariaDB may otherwise set it to now
            ]);
        }

        Schema::table('vehicle_movements', function (Blueprint $table) {
            $table->string('chit_number', 20)->nullable(false)->change();
            $table->unique('chit_number');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_movements', function (Blueprint $table) {
            $table->dropUnique(['chit_number']);
            $table->dropColumn('chit_number');
        });
    }
};
