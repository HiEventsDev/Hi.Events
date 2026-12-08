<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $values = [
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
        ];
        $quoted = implode(', ', array_map(fn ($v) => "'".$v."'", $values));

        DB::statement('ALTER TABLE events DROP CONSTRAINT IF EXISTS events_category_check');
        DB::statement("ALTER TABLE events ADD CONSTRAINT events_category_check CHECK (category IN ($quoted))");
    }

    public function down(): void
    {
        $originalValues = [
            'SOCIAL', 'FOOD_DRINK', 'CHARITY',
            'MUSIC', 'ART', 'COMEDY', 'THEATER',
            'BUSINESS', 'TECH', 'EDUCATION', 'WORKSHOP',
            'SPORTS', 'FESTIVAL', 'NIGHTLIFE',
            'OTHER',
        ];
        $quoted = implode(', ', array_map(fn ($v) => "'".$v."'", $originalValues));

        DB::statement("UPDATE events SET category = 'OTHER' WHERE category IS NOT NULL AND category NOT IN ($quoted)");

        DB::statement('ALTER TABLE events DROP CONSTRAINT IF EXISTS events_category_check');
        DB::statement("ALTER TABLE events ADD CONSTRAINT events_category_check CHECK (category IN ($quoted))");
    }
};
