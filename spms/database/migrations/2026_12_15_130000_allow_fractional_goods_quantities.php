<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Way bills list amounts such as 2.5 tons, which an integer column cut to 2.
     */
    public function up(): void
    {
        Schema::table('goods_items', function (Blueprint $table) {
            $table->decimal('quantity', 14, 3)->change();
        });
    }

    /**
     * Going back rounds any fractional quantities.
     */
    public function down(): void
    {
        Schema::table('goods_items', function (Blueprint $table) {
            $table->integer('quantity')->change();
        });
    }
};
