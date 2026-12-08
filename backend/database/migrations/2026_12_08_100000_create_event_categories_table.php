<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULTS = [
        'NIGHTLIFE' => ['Nightlife', '🪩', 'TICKETS'],
        'FESTIVAL' => ['Festival', '🎪', 'TICKETS'],
        'SEASONAL' => ['Seasonal', '🎊', 'TICKETS'],
        'MUSIC' => ['Music', '🎵', 'TICKETS'],
        'SPORTS' => ['Sports', '⚽', 'TICKETS'],
        'COMEDY' => ['Comedy', '😂', 'TICKETS'],
        'THEATER' => ['Theater', '🎭', 'TICKETS'],
        'FILM' => ['Film', '🎬', 'TICKETS'],
        'DANCE' => ['Dance', '💃', 'CLASSES'],
        'ART' => ['Art', '🎨', 'TICKETS'],
        'SOCIAL' => ['Social', '🤝', 'TICKETS'],
        'FAMILY' => ['Family', '👨‍👩‍👧‍👦', 'TICKETS'],
        'HOBBIES' => ['Hobbies', '🧩', 'TICKETS'],
        'FOOD_DRINK' => ['Food & Drink', '🍽️', 'TICKETS'],
        'WELLNESS' => ['Wellness', '🧘', 'CLASSES'],
        'SPIRITUALITY' => ['Spirituality', '🙏', 'CLASSES'],
        'OUTDOORS' => ['Outdoors', '🏞️', 'TICKETS'],
        'TOURS' => ['Tours', '🗺️', 'BOOKINGS'],
        'CHARITY' => ['Charity', '🎗️', 'TICKETS'],
        'BUSINESS' => ['Business', '💼', 'PASSES'],
        'TECH' => ['Tech', '💻', 'PASSES'],
        'EDUCATION' => ['Education', '📚', 'REGISTRATIONS'],
        'WORKSHOP' => ['Workshop', '🛠️', 'REGISTRATIONS'],
        'OTHER' => ['Other', '🤔', 'TICKETS'],
    ];

    public function up(): void
    {
        Schema::create('event_categories', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->string('name', 100);
            $table->string('emoji', 16)->nullable();
            $table->string('terminology', 20)->default('TICKETS');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        $rows = [];
        $order = 0;
        foreach (self::DEFAULTS as $key => [$name, $emoji, $terminology]) {
            $rows[] = [
                'key' => $key,
                'name' => $name,
                'emoji' => $emoji,
                'terminology' => $terminology,
                'sort_order' => $order += 10,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('event_categories')->insert($rows);

        DB::statement('ALTER TABLE events DROP CONSTRAINT IF EXISTS events_category_check');
        DB::statement('ALTER TABLE events ALTER COLUMN category TYPE VARCHAR(32)');
    }

    public function down(): void
    {
        Schema::dropIfExists('event_categories');
    }
};
