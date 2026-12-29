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
        Schema::table('athletes', function (Blueprint $table) {
            $table->string('profile_link_hash', 64)->nullable()->unique();
            $table->timestamp('profile_link_expires_at')->nullable();
            $table->timestamp('profile_link_submitted_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropUnique(['profile_link_hash']);
            $table->dropColumn(['profile_link_hash', 'profile_link_expires_at', 'profile_link_submitted_at']);
        });
    }
};
