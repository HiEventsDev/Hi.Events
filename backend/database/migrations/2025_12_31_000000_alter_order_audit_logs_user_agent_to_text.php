<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_audit_logs', function (Blueprint $table): void {
            $table->text('user_agent')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('order_audit_logs', function (Blueprint $table): void {
            $table->string('user_agent')->nullable()->change();
        });
    }
};
