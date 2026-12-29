<?php

use App\Models\Athlete;
use App\Models\Coach;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->athlete = Athlete::factory()->create(['name' => 'Jordan Lee']);
});

function profileLinkToken(Athlete $athlete): string
{
    return basename($athlete->createProfileLink());
}

test('staff can create, replace and turn off the private link', function () {
    $staff = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
    $page = Livewire::actingAs($staff)->test('pages::athletes.show', ['athlete' => $this->athlete])->call('createProfileLink');
    $first = $page->get('newProfileLink');

    $page->assertSee($first)->assertSee('Works until');
    expect($this->athlete->refresh()->profile_link_hash)->toBe(hash('sha256', basename($first)));
    auth()->logout();
    $this->get($first)->assertOk();

    $this->actingAs($staff);
    $second = $page->call('createProfileLink')->get('newProfileLink');
    auth()->logout();
    $this->get($first)->assertGone();
    $this->get($second)->assertOk();

    $this->actingAs($staff);
    $page->call('turnOffProfileLink')->assertSet('newProfileLink', null);
    auth()->logout();
    $this->get($second)->assertGone()->assertSee('This link no longer works');
});

test('users without athlete access cannot control the link', function () {
    $staff = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
    $page = Livewire::actingAs($staff)->test('pages::athletes.show', ['athlete' => $this->athlete]);
    $this->actingAs(User::factory()->create());

    $page->call('createProfileLink')->assertForbidden();
    expect($this->athlete->refresh()->profile_link_hash)->toBeNull();
});

test('a wrong or expired link is refused', function () {
    $token = profileLinkToken($this->athlete);

    $this->get(route('athletes.profile-link', 'wrong'))->assertGone();
    $this->travel(15)->days();
    $this->get(route('athletes.profile-link', $token))->assertGone();
});

test('an open page stops working once the link is turned off', function () {
    $page = Livewire::test('pages::athletes.profile-link', ['token' => profileLinkToken($this->athlete)])->set('form.team', 'Bulls');
    $this->athlete->refresh()->turnOffProfileLink();

    $page->call('send')->assertStatus(410);
    expect($this->athlete->refresh()->team)->toBeNull();
});

test('the page never shows what is on file', function () {
    $this->athlete->update(['email' => 'secret@example.com', 'medical_notes' => 'Peanut allergy', 'guardian_phone' => '555-555-0177']);
    $this->athlete->coaches()->attach(Coach::factory()->create(['name' => 'Hidden Coach']), ['slot' => 1]);

    $this->get(route('athletes.profile-link', profileLinkToken($this->athlete)))
        ->assertOk()
        ->assertSee(['Hi Jordan', 'Email (on file)', 'Coach 1 (on file)', 'noindex'])
        ->assertDontSee(['secret@example.com', 'Peanut', '555-555-0177', 'Hidden Coach', 'Lee']);
});

test('the athlete fills in fields and uploads files, and blanks erase nothing', function () {
    $this->athlete->update(['email' => 'keep@example.com', 'id_photo_path' => 'athletes/old.jpg']);
    Storage::disk('local')->put('athletes/old.jpg', 'old');

    Livewire::test('pages::athletes.profile-link', ['token' => profileLinkToken($this->athlete)])
        ->set('form.team', 'Bulls')
        ->set('form.height_feet', '5')
        ->set('form.height_inches', '10')
        ->set('uploads.id_photo_path', UploadedFile::fake()->image('me.jpg'))
        ->set('uploads.action_video_path', UploadedFile::fake()->create('run.mp4', 2000, 'video/mp4'))
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Thank you')
        ->assertSet('form.team', '');

    $athlete = $this->athlete->refresh();

    expect($athlete->only('name', 'email', 'team', 'height_inches'))->toBe(['name' => 'Jordan Lee', 'email' => 'keep@example.com', 'team' => 'Bulls', 'height_inches' => 70])
        ->and($athlete->profile_link_submitted_at)->not->toBeNull()
        ->and(Activity::where('description', 'profile sent from the private link')->count())->toBe(1);
    Storage::disk('local')->assertExists([$athlete->id_photo_path, $athlete->action_video_path])->assertMissing('athletes/old.jpg');
});

test('health answers are added to what staff already have', function () {
    $this->travelTo('2027-01-01 20:00:00');
    $this->athlete->update(['medical_notes' => 'Peanut allergy']);

    Livewire::test('pages::athletes.profile-link', ['token' => profileLinkToken($this->athlete)])
        ->set('form.medical_notes', 'ACL repair')->call('send')->assertHasNoErrors();

    expect($this->athlete->refresh()->medical_notes)->toBe("Peanut allergy\n\nAdded by the athlete Jan 1, 2027:\nACL repair");
});

test('staff-only fields are ignored', function () {
    Livewire::test('pages::athletes.profile-link', ['token' => profileLinkToken($this->athlete)])
        ->set('form.team', 'Bulls')
        ->set('form.session_rate', '0')
        ->set('form.status', 'inactive')
        ->set('form.sms_reminders_opt_in', true)
        ->set('form.id_photo_path', 'patients/1/private.pdf')
        ->call('send');

    expect($this->athlete->refresh()->only('team', 'session_rate', 'status', 'sms_reminders_opt_in', 'id_photo_path'))
        ->toBe(['team' => 'Bulls', 'session_rate' => '50.00', 'status' => 'active', 'sms_reminders_opt_in' => false, 'id_photo_path' => null]);
});

test('text consent is kept unless the number to text changes', function () {
    $this->athlete->update(['sms_reminders_opt_in' => true]);
    $page = Livewire::test('pages::athletes.profile-link', ['token' => profileLinkToken($this->athlete)]);

    $page->set('form.phone', '(555) 555-0100')->call('send')->assertHasNoErrors();
    expect($this->athlete->refresh()->sms_reminders_opt_in)->toBeTrue();

    $page->set('form.phone', '555-555-0199')->call('send')->assertHasNoErrors();
    expect($this->athlete->refresh()->sms_reminders_opt_in)->toBeFalse();
});

test('typed coaches fill their own line without changing listed contact details', function () {
    $first = Coach::factory()->create(['name' => 'Ana Cruz', 'phone' => '111', 'email' => null]);
    $this->athlete->coaches()->attach($first, ['slot' => 1]);
    $listed = Coach::factory()->create(['name' => 'Ben Diaz', 'phone' => '222', 'email' => null]);

    Livewire::test('pages::athletes.profile-link', ['token' => profileLinkToken($this->athlete)])
        ->set('coachSlots.1.name', 'ben diaz')
        ->set('coachSlots.1.phone', '999')
        ->set('coachSlots.1.email', 'ben@example.com')
        ->call('send')->assertHasNoErrors();

    expect($this->athlete->coaches()->pluck('slot', 'name')->map(fn ($slot) => (int) $slot)->all())->toBe(['Ana Cruz' => 1, 'Ben Diaz' => 2])
        ->and($listed->refresh()->only('phone', 'email'))->toBe(['phone' => '222', 'email' => 'ben@example.com']);
});

test('bad files, contact details without a coach name and empty forms are refused', function () {
    $page = Livewire::test('pages::athletes.profile-link', ['token' => profileLinkToken($this->athlete)]);

    $page->call('send')->assertHasErrors('send');
    $page->set('coachSlots.0.phone', '555')
        ->set('uploads.id_photo_path', UploadedFile::fake()->create('bad.pdf', 10, 'application/pdf'))
        ->call('send')
        ->assertHasErrors(['uploads.id_photo_path', 'coachSlots.0.name']);

    expect($this->athlete->refresh()->profile_link_submitted_at)->toBeNull();
});

test('sending over and over is limited', function () {
    $page = Livewire::test('pages::athletes.profile-link', ['token' => profileLinkToken($this->athlete)]);

    foreach (range(1, 20) as $attempt) {
        $page->set('form.team', "Team {$attempt}")->call('send')->assertHasNoErrors();
    }

    $page->set('form.team', 'Too many')->call('send')->assertHasErrors('send');
    expect($this->athlete->refresh()->team)->toBe('Team 20');
});
