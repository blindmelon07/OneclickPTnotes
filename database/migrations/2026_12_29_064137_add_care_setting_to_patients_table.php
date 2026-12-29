<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Existing patients with an agency are home health. The rest stay null,
     * to be categorized by staff rather than guessed at.
     */
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->string('care_setting')->nullable()->index()->after('name');
        });

        DB::table('patients')
            ->whereNotNull('home_health_agency_id')
            ->update(['care_setting' => 'home_health']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['care_setting']);
            $table->dropColumn('care_setting');
        });
    }
};
