<?php

use App\Actions\Visits\SendVisitReminder;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'services.twilio.sid' => 'AC123',
        'services.twilio.token' => 'secret',
        'services.twilio.from' => '+15550001111',
    ]);

    Http::preventStrayRequests();

    $this->patient = Patient::factory()->active()->create([
        'phone' => '(555) 123-4567',
        'sms_reminders_opt_in' => true,
        'diagnosis' => 'Left knee osteoarthritis',
    ]);
});

/**
 * Fake Twilio accepting every message.
 */
function fakeTwilioSuccess(): void
{
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM123'], 201)]);
}

test('opted-in patients are texted about a visit in the next 24 hours', function () {
    fakeTwilioSuccess();
    $clinic = Clinic::factory()->create(['name' => 'Main Street Clinic', 'address' => '12 Main St', 'phone' => '555-999-0000']);
    $visit = Visit::factory()->for($this->patient)->create([
        'clinic_id' => $clinic->id,
        'scheduled_at' => now()->addHours(20),
    ]);

    $this->artisan('visits:send-reminders')->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/AC123/Messages.json'
        && $request['To'] === '+15551234567'
        && $request['From'] === '+15550001111'
        && str_contains($request['Body'], 'Main Street Clinic, 12 Main St')
        && str_contains($request['Body'], '555-999-0000')
        && str_contains($request['Body'], 'Reply STOP')
        && ! str_contains($request['Body'], 'osteoarthritis'));

    expect($visit->fresh()->reminder_sent_at)->not->toBeNull();
});

test('a reminder is only sent once per visit', function () {
    fakeTwilioSuccess();
    Visit::factory()->for($this->patient)->create(['scheduled_at' => now()->addHours(20)]);

    $this->artisan('visits:send-reminders');
    $this->artisan('visits:send-reminders');

    Http::assertSentCount(1);
});

test('no reminder is sent for patients who have not opted in, are not active, or have visits outside the window', function () {
    fakeTwilioSuccess();
    $notOptedIn = Patient::factory()->active()->create(['phone' => '5551234567', 'sms_reminders_opt_in' => false]);
    $discharged = Patient::factory()->discharged()->create(['phone' => '5551234567', 'sms_reminders_opt_in' => true]);

    Visit::factory()->for($notOptedIn)->create(['scheduled_at' => now()->addHours(20)]);
    Visit::factory()->for($discharged)->create(['scheduled_at' => now()->addHours(20)]);
    Visit::factory()->for($this->patient)->create(['scheduled_at' => now()->addHours(30)]);
    Visit::factory()->for($this->patient)->create(['scheduled_at' => now()->subHour()]);

    $this->artisan('visits:send-reminders')->assertSuccessful();

    Http::assertNothingSent();
});

test('nothing is sent while twilio is not configured', function () {
    fakeTwilioSuccess();
    config(['services.twilio.sid' => null]);
    $visit = Visit::factory()->for($this->patient)->create(['scheduled_at' => now()->addHours(20)]);

    $this->artisan('visits:send-reminders')->assertSuccessful();

    Http::assertNothingSent();
    expect($visit->fresh()->reminder_sent_at)->toBeNull();
});

test('a failed send is left unmarked so the next run retries it', function () {
    Http::fake(['api.twilio.com/*' => Http::response(['code' => 30001], 500)]);
    $visit = Visit::factory()->for($this->patient)->create(['scheduled_at' => now()->addHours(20)]);

    $this->artisan('visits:send-reminders')->assertSuccessful();

    expect($visit->fresh()->reminder_sent_at)->toBeNull();
});

test('a patient who replied STOP is opted out', function () {
    Http::fake(['api.twilio.com/*' => Http::response(['code' => SendVisitReminder::TWILIO_UNSUBSCRIBED_ERROR], 400)]);
    Visit::factory()->for($this->patient)->create(['scheduled_at' => now()->addHours(20)]);

    $this->artisan('visits:send-reminders')->assertSuccessful();

    expect($this->patient->fresh()->sms_reminders_opt_in)->toBeFalse();
});

test('a messaging service sid is sent as MessagingServiceSid', function () {
    fakeTwilioSuccess();
    config(['services.twilio.from' => 'MG123']);
    Visit::factory()->for($this->patient)->create(['scheduled_at' => now()->addHours(20)]);

    $this->artisan('visits:send-reminders');

    Http::assertSent(fn (Request $request) => $request['MessagingServiceSid'] === 'MG123');
});

test('phone numbers are normalized to E.164', function (?string $phone, ?string $expected) {
    expect(SendVisitReminder::toE164($phone))->toBe($expected);
})->with([
    ['(555) 123-4567', '+15551234567'],
    ['555.123.4567', '+15551234567'],
    ['+1 555 123 4567', '+15551234567'],
    ['123-4567', null],
    [null, null],
]);

test('staff can record a patient\'s consent to reminder texts', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create()->assignRole('admin');
    $patient = Patient::factory()->create(['sms_reminders_opt_in' => false]);

    Livewire::actingAs($admin)
        ->test('pages::patients.show', ['patient' => $patient])
        ->set('sms_reminders_opt_in', true)
        ->call('updatePatient')
        ->assertHasNoErrors();

    expect($patient->fresh()->sms_reminders_opt_in)->toBeTrue();
});
