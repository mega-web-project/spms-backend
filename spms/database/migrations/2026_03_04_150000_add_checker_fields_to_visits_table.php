<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The live database got these by hand, before this ran there, so whatever exists is left as it is. */
    public function up(): void
    {
        foreach (['checked_in_by' => 'checked_in_at', 'checked_out_by' => 'checked_out_at'] as $column => $after) {
            if (! Schema::hasColumn('visits', $column)) {
                Schema::table('visits', function (Blueprint $table) use ($column, $after) {
                    $table->foreignId($column)
                        ->nullable()
                        ->after($after)
                        ->constrained('users')
                        ->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['checked_in_by']);
            $table->dropForeign(['checked_out_by']);
            $table->dropColumn(['checked_in_by', 'checked_out_by']);
        });
    }
};
