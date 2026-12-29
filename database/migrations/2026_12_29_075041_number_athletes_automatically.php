<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Number the athletes already registered, oldest first. A plain number
     * someone typed is kept; anything else gets the next free one.
     */
    public function up(): void
    {
        $athletes = DB::table('athletes')->orderBy('id')->get(['id', 'athlete_number']);
        $kept = $athletes
            ->filter(fn (object $athlete): bool => preg_match('/^[1-9]\d{0,8}$/', (string) $athlete->athlete_number) === 1)
            ->unique('athlete_number');
        $next = (int) $kept->max(fn (object $athlete): int => (int) $athlete->athlete_number) + 1;

        foreach ($athletes->whereNotIn('id', $kept->pluck('id')) as $athlete) {
            DB::table('athletes')->where('id', $athlete->id)->update(['athlete_number' => $next++]);
        }

        Schema::table('athletes', function (Blueprint $table) {
            $table->unsignedInteger('athlete_number')->nullable()->change();
            $table->unique('athlete_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropUnique(['athlete_number']);
            $table->string('athlete_number')->nullable()->change();
        });
    }
};
