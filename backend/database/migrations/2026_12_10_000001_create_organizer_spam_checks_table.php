<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizer_spam_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organizer_id')->constrained('organizers');
            $table->string('status');
            $table->json('verdict')->nullable();
            $table->string('content_hash', 64);
            $table->timestamp('checked_at');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organizer_id', 'content_hash']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizer_spam_checks');
    }
};
