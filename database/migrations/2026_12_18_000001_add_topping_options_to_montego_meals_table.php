<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The admin foods form has always collected optional add-on toppings and
     * the Firestore schema expects a toppingOptions map, but the column was
     * never created, so the data was dropped on save.
     */
    public function up(): void
    {
        Schema::table('montego_meals', function (Blueprint $table) {
            if (!Schema::hasColumn('montego_meals', 'topping_options')) {
                $table->json('topping_options')->nullable()->after('customization_groups');
            }
        });
    }

    public function down(): void
    {
        Schema::table('montego_meals', function (Blueprint $table) {
            if (Schema::hasColumn('montego_meals', 'topping_options')) {
                $table->dropColumn('topping_options');
            }
        });
    }
};
