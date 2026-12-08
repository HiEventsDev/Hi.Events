<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->enum('category', [
                'SOCIAL',
                'FAMILY',
                'HOBBIES',
                'FOOD_DRINK',
                'WELLNESS',
                'SPIRITUALITY',
                'OUTDOORS',
                'TOURS',
                'CHARITY',
                'MUSIC',
                'ART',
                'COMEDY',
                'THEATER',
                'FILM',
                'DANCE',
                'BUSINESS',
                'TECH',
                'EDUCATION',
                'WORKSHOP',
                'SPORTS',
                'FESTIVAL',
                'SEASONAL',
                'NIGHTLIFE',
                'OTHER',
            ])->default('OTHER');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }
};
