<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('filled_out_by')->nullable();
            $table->string('athlete_number')->nullable();
            $table->string('school')->nullable();
            $table->string('athlete_level')->nullable();
            $table->string('nationality')->nullable();
            $table->string('occupation')->nullable();
            $table->string('gender')->nullable();
            $table->string('father_name')->nullable();
            $table->string('father_phone')->nullable();
            $table->string('father_email')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('mother_phone')->nullable();
            $table->string('mother_email')->nullable();
            $table->string('emergency_contact_email')->nullable();
            $table->string('emergency_contact_relationship')->nullable();
            $table->string('target_competition')->nullable();
            $table->date('date_enrolled')->nullable();
            $table->unsignedSmallInteger('height_inches')->nullable();
            $table->decimal('weight_lbs', 5, 1)->nullable();
            $table->date('target_competition_date')->nullable();
            $table->text('short_term_goal')->nullable();
            $table->text('long_term_goal')->nullable();
            $table->text('target_performance')->nullable();
            $table->text('strengths')->nullable();
            $table->text('weaknesses')->nullable();
            $table->text('current_issues')->nullable();
            $table->json('baseline_assessment')->nullable();
            $table->string('id_photo_path')->nullable();
            $table->string('full_body_photo_path')->nullable();
            $table->string('action_photo_path')->nullable();
            $table->string('action_video_path')->nullable();
        });

        // Athletes registered with one full name: the last word becomes the last name.
        DB::table('athletes')->orderBy('id')->each(function (object $athlete): void {
            $name = Str::squish($athlete->name);

            DB::table('athletes')->where('id', $athlete->id)->update([
                'first_name' => str_contains($name, ' ') ? Str::beforeLast($name, ' ') : $name,
                'last_name' => str_contains($name, ' ') ? Str::afterLast($name, ' ') : null,
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropColumn([
                'first_name', 'last_name', 'filled_out_by', 'athlete_number', 'school', 'athlete_level',
                'nationality', 'occupation', 'gender', 'father_name', 'father_phone', 'father_email',
                'mother_name', 'mother_phone', 'mother_email', 'emergency_contact_email',
                'emergency_contact_relationship', 'target_competition', 'date_enrolled', 'height_inches',
                'weight_lbs', 'target_competition_date', 'short_term_goal', 'long_term_goal',
                'target_performance', 'strengths', 'weaknesses', 'current_issues', 'baseline_assessment',
                'id_photo_path', 'full_body_photo_path', 'action_photo_path', 'action_video_path',
            ]);
        });
    }
};
