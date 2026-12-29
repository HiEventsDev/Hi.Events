<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_tip_dismissals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('tip', 50);
            $table->timestamps();

            $table->unique(['user_id', 'tip']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('feature_tips_hidden_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('feature_tips_hidden_at');
        });

        Schema::dropIfExists('feature_tip_dismissals');
    }
};
