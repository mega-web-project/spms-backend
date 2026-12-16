<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Vehicle Movement Authorisation Chit: one row is one chit, from request to return.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_movements', function (Blueprint $table) {
            $table->id();

            // pending, approved, out, returned, declined, cancelled
            $table->string('status', 20)->default('pending');

            // Request
            $table->foreignId('requested_by')->constrained('users');
            $table->string('department', 100)->nullable(); // as it was when requested
            $table->string('destination');
            $table->string('purpose');
            $table->text('notes')->nullable();
            // dateTime, not timestamp: older MariaDB refuses a second required timestamp, and resets the first on every save
            $table->dateTime('planned_departure_at');
            $table->dateTime('planned_return_at');

            // Authorisation by logistics
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles');
            $table->foreignId('driver_id')->nullable()->constrained('drivers');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();

            // Gate, leaving
            $table->timestamp('departed_at')->nullable();
            $table->foreignId('departure_verified_by')->nullable()->constrained('users');
            $table->text('driver_signature')->nullable(); // small PNG, as a data URL
            $table->boolean('carrying_goods')->default(false);
            $table->json('waybill_details')->nullable();

            // Gate, back
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('return_verified_by')->nullable()->constrained('users');
            $table->text('return_note')->nullable();

            $table->timestamps();

            $table->index(['status', 'planned_departure_at']);
            $table->index(['vehicle_id', 'status']);
            $table->index(['driver_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_movements');
    }
};
