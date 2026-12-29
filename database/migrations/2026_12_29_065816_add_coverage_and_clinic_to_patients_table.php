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
        Schema::table('patients', function (Blueprint $table) {
            $table->foreignId('clinic_id')->nullable()->after('home_health_agency_id')->constrained()->nullOnDelete();
            $table->string('coverage_type')->nullable()->index()->after('clinic_id');
            $table->foreignId('coverage_option_id')->nullable()->after('coverage_type')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coverage_option_id');
            $table->dropIndex(['coverage_type']);
            $table->dropColumn('coverage_type');
            $table->dropConstrainedForeignId('clinic_id');
        });
    }
};
