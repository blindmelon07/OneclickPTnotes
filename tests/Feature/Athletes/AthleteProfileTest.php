<?php

use App\Models\Athlete;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->staff = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
});

test('the whole profile is saved and shown', function () {
    $this->travelTo('2027-01-01 20:00:00');

    $fields = [
        'filled_out_by' => 'Coach',
        'first_name' => 'Jordan',
        'last_name' => 'Lee',
        'gender' => 'Female',
        'height_feet' => '5',
        'height_inches' => '10',
        'weight_lbs' => '154.5',
        'nationality' => 'Filipino',
        'occupation' => 'Student',
        'school' => 'UCLA',
        'athlete_level' => 'Collegiate Varsity',
        'father_name' => 'Sam Lee',
        'father_email' => 'sam@example.com',
        'mother_name' => 'Kim Lee',
        'emergency_contact_name' => 'Robin Cruz',
        'emergency_contact_relationship' => 'Aunt',
        'emergency_contact_email' => 'robin@example.com',
        'short_term_goal' => 'Run without pain',
        'long_term_goal' => 'Qualify for nationals',
        'target_performance' => '10k under 38 minutes',
        'target_competition' => 'LA Marathon',
        'target_competition_date' => '2027-01-31',
        'strengths' => 'Endurance',
        'weaknesses' => 'Hip mobility',
        'medical_notes' => 'ACL repair 2024',
        'current_issues' => 'Tight left calf',
        'baseline_assessment.blood_pressure' => '118/76',
        'baseline_assessment.grip_strength_right' => '95 lbs',
        'session_rate' => '50',
    ];

    $form = Livewire::actingAs($this->staff)->test('pages::athletes.edit')->assertSet('form.date_enrolled', '2027-01-01');

    foreach ($fields as $field => $value) {
        $form->set("form.{$field}", $value);
    }

    $form->assertSee('30 days to go')->assertSee('22.2')->call('save')->assertHasNoErrors();

    $athlete = Athlete::sole();

    expect($athlete->name)->toBe('Jordan Lee')
        ->and($athlete->height_inches)->toBe(70)
        ->and($athlete->bmi())->toBe(22.2)
        ->and($athlete->baseline_assessment)->toBe(['blood_pressure' => '118/76', 'grip_strength_right' => '95 lbs']);

    $this->actingAs($this->staff)->get(route('athletes.show', $athlete))->assertOk()->assertSee([
        'Athlete #', 'Coach', 'Female', '5 ft 10 in', '154.5 lbs', 'Filipino', 'Student', 'UCLA', 'Collegiate Varsity', 'Sam Lee', 'Kim Lee',
        'Aunt', 'robin@example.com', 'Run without pain', 'Qualify for nationals', '10k under 38 minutes', 'LA Marathon', '30 days to go',
        'Endurance', 'Hip mobility', 'ACL repair 2024', 'Tight left calf', '118/76', '95 lbs', '22.2',
    ]);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit', ['athlete' => $athlete])
        ->assertSet('form.height_feet', 5)
        ->assertSet('form.height_inches', 10)
        ->assertSet('form.target_competition_date', '2027-01-31')
        ->assertSet('form.baseline_assessment.blood_pressure', '118/76')
        ->assertSet('form.baseline_assessment.balance', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($athlete->fresh()->height_inches)->toBe(70);
});

test('choices must come from the form and numbers must make sense', function () {
    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit')
        ->set('form.athlete_level', 'Superhero')
        ->set('form.gender', 'X')
        ->set('form.filled_out_by', 'Neighbor')
        ->set('form.height_inches', '14')
        ->set('form.mother_email', 'nope')
        ->call('save')
        ->assertHasErrors(['form.athlete_level', 'form.gender', 'form.filled_out_by', 'form.height_feet', 'form.height_inches', 'form.mother_email']);
});

test('the competition countdown counts clinic days', function (string $date, string $expected) {
    // Still January 1 in Los Angeles, already January 2 in UTC.
    $this->travelTo('2027-01-02 03:00:00');

    expect(Athlete::countdownTo($date))->toBe($expected);
})->with([
    ['2027-01-03', '2 days to go'],
    ['2027-01-02', '1 day to go'],
    ['2027-01-01', 'Today'],
    ['2026-12-31', 'Date has passed'],
]);

test('a full name given on its own is split, and stays in step', function () {
    $athlete = Athlete::factory()->create(['name' => 'Mary Ann Cruz']);

    expect([$athlete->first_name, $athlete->last_name])->toBe(['Mary Ann', 'Cruz']);

    $athlete->update(['last_name' => 'Santos']);

    expect($athlete->fresh()->name)->toBe('Mary Ann Santos');
});

test('pictures and a video are uploaded, viewed, replaced and removed', function () {
    $athlete = Athlete::factory()->create();

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit', ['athlete' => $athlete])
        ->set('uploads.id_photo_path', UploadedFile::fake()->image('face.jpg'))
        ->set('uploads.action_video_path', UploadedFile::fake()->create('run.mp4', 50000, 'video/mp4'))
        ->call('save')
        ->assertHasNoErrors();

    $athlete->refresh();
    $firstPhoto = $athlete->id_photo_path;

    Storage::disk('local')->assertExists([$firstPhoto, $athlete->action_video_path]);
    $this->actingAs($this->staff)->get($athlete->mediaUrl('id-photo'))->assertOk();
    Storage::disk('local')->put($athlete->action_video_path, str_repeat('x', 500));
    $this->actingAs($this->staff)->get($athlete->mediaUrl('action-video'), ['Range' => 'bytes=0-99'])->assertStatus(206);
    $this->actingAs($this->staff)->get(route('athletes.media', [$athlete, 'action-photo']))->assertNotFound();
    $this->actingAs($this->staff)->get("/athletes/{$athlete->id}/media/medical_notes")->assertNotFound();

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit', ['athlete' => $athlete])
        ->set('uploads.id_photo_path', UploadedFile::fake()->image('new-face.png'))
        ->call('save')
        ->assertHasNoErrors();

    $secondPhoto = $athlete->fresh()->id_photo_path;
    Storage::disk('local')->assertMissing($firstPhoto)->assertExists($secondPhoto);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit', ['athlete' => $athlete->fresh()])
        ->call('removeMedia', 'id-photo');

    Storage::disk('local')->assertMissing($secondPhoto);
    expect($athlete->fresh()->id_photo_path)->toBeNull();
});

test('only pictures and videos are accepted', function () {
    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit', ['athlete' => Athlete::factory()->create()])
        ->set('uploads.id_photo_path', UploadedFile::fake()->create('page.html', 10, 'text/html'))
        ->set('uploads.full_body_photo_path', UploadedFile::fake()->image('big.jpg')->size(10241))
        ->set('uploads.action_video_path', UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors(['uploads.id_photo_path', 'uploads.full_body_photo_path', 'uploads.action_video_path']);
});

test('athlete pictures need the athletes permission', function () {
    $athlete = Athlete::factory()->create(['id_photo_path' => 'athletes/1/face.jpg']);
    Storage::disk('local')->put('athletes/1/face.jpg', 'x');

    $this->get($athlete->mediaUrl('id-photo'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('staff'))->get($athlete->mediaUrl('id-photo'))->assertForbidden();
});

test('a minor without a guardian is reminded through a parent', function () {
    $athlete = Athlete::factory()->create(['date_of_birth' => now()->subYears(15), 'mother_phone' => '555-333-4444']);

    expect($athlete->reminderPhone())->toBe('555-333-4444');

    $athlete->father_phone = '555-222-3333';
    expect($athlete->reminderPhone())->toBe('555-222-3333');

    $athlete->guardian_phone = '555-111-2222';
    expect($athlete->reminderPhone())->toBe('555-111-2222');
});

test('athletes are numbered automatically in order', function () {
    $first = Athlete::factory()->create(['name' => 'Avery Cole']);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit')
        ->assertSee('Given when you save')
        ->set('form.first_name', 'Blake')
        ->set('form.last_name', 'Diaz')
        ->set('form.session_rate', '50')
        ->set('form.athlete_number', '99')
        ->call('save')
        ->assertHasNoErrors();

    $second = Athlete::firstWhere('name', 'Blake Diaz');

    expect([$first->athlete_number, $second->athlete_number])->toBe([1, 2]);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit', ['athlete' => $first])
        ->call('save')
        ->assertHasNoErrors();

    expect($first->fresh()->athlete_number)->toBe(1);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.index')
        ->call('sort', 'number')
        ->call('sort', 'number')
        ->assertSeeInOrder(['Blake Diaz', 'Avery Cole'])
        ->set('search', '#2')
        ->assertSee('Blake Diaz')
        ->assertDontSee('Avery Cole');
});

test('athletes registered before numbering are numbered without losing typed numbers', function () {
    $migration = require glob(database_path('migrations/*_number_athletes_automatically.php'))[0];
    $migration->down();

    DB::table('athletes')->insert([
        ['name' => 'A', 'athlete_number' => null],
        ['name' => 'B', 'athlete_number' => '7'],
        ['name' => 'C', 'athlete_number' => 'RB-1'],
        ['name' => 'D', 'athlete_number' => '7'],
    ]);

    $migration->up();

    expect(DB::table('athletes')->orderBy('id')->pluck('athlete_number')->map(fn ($number) => (int) $number)->all())->toBe([8, 7, 9, 10]);
});
