<?php

use App\Actions\Visits\SendVisitReminder;
use App\Models\Athlete;
use App\Models\AthleteVisit;
use App\Models\User;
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

    // 10 AM in Los Angeles.
    $this->travelTo('2026-01-15 18:00:00');

    $this->athlete = Athlete::factory()->create([
        'name' => 'Jordan Lee',
        'phone' => '(555) 123-4567',
        'sms_reminders_opt_in' => true,
        'medical_notes' => 'Asthma',
    ]);
});

/**
 * Fake Twilio's answer to every message.
 *
 * @param  array<string, mixed>  $body
 */
function fakeTwilio(array $body = ['sid' => 'SM123'], int $status = 201): void
{
    Http::fake(['api.twilio.com/*' => Http::response($body, $status)]);
}

test('an athlete is texted the total of their unpaid sessions', function () {
    fakeTwilio();
    AthleteVisit::factory()->for($this->athlete)->count(2)->create(['checked_in_at' => now()->subDays(2), 'amount' => 50]);

    $this->artisan('athletes:send-payment-reminders')->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['To'] === '+15551234567'
        && str_contains($request['Body'], 'Jordan Lee has 2 unpaid training sessions totaling $100.00')
        && str_contains($request['Body'], 'Reply STOP')
        && ! str_contains($request['Body'], 'Asthma'));

    expect($this->athlete->fresh()->payment_reminder_sent_at)->not->toBeNull();
});

test('reminders repeat weekly until the session is paid', function () {
    fakeTwilio();
    $visit = AthleteVisit::factory()->for($this->athlete)->create(['checked_in_at' => now()->subDay(), 'amount' => 50]);

    $this->artisan('athletes:send-payment-reminders');
    $this->travel(6)->days();
    $this->artisan('athletes:send-payment-reminders');
    Http::assertSentCount(1);

    // A few seconds earlier in the day than the last run still counts as day seven.
    $this->travelTo('2026-01-22 17:59:50');
    $this->artisan('athletes:send-payment-reminders');
    Http::assertSentCount(2);

    $visit->update(['paid_at' => now()]);
    $this->travel(8)->days();
    $this->artisan('athletes:send-payment-reminders');
    Http::assertSentCount(2);
});

test('no automatic reminder without consent, when inactive, for free sessions or for today\'s session', function () {
    fakeTwilio();
    $yesterday = ['checked_in_at' => now()->subDay(), 'amount' => 50];

    AthleteVisit::factory()->for(Athlete::factory()->create(['sms_reminders_opt_in' => false]))->create($yesterday);
    AthleteVisit::factory()->for(Athlete::factory()->create(['sms_reminders_opt_in' => true, 'status' => Athlete::STATUS_INACTIVE]))->create($yesterday);
    AthleteVisit::factory()->for($this->athlete)->create([...$yesterday, 'amount' => 0]);
    AthleteVisit::factory()->for($this->athlete)->create(['checked_in_at' => now()->subHour(), 'amount' => 50]);

    $this->artisan('athletes:send-payment-reminders')->assertSuccessful();

    Http::assertNothingSent();
});

test('a minor\'s reminder goes to their guardian', function () {
    $this->athlete->update(['date_of_birth' => now()->subYears(15), 'guardian_phone' => '555-222-3333']);

    expect($this->athlete->reminderPhone())->toBe('555-222-3333');

    $this->athlete->update(['date_of_birth' => now()->subYears(25)]);

    expect($this->athlete->reminderPhone())->toBe('(555) 123-4567');
});

test('an athlete who replied STOP is opted out', function () {
    fakeTwilio(['code' => SendVisitReminder::TWILIO_UNSUBSCRIBED_ERROR], 400);
    AthleteVisit::factory()->for($this->athlete)->create(['checked_in_at' => now()->subDay(), 'amount' => 50]);

    $this->artisan('athletes:send-payment-reminders')->assertSuccessful();

    expect($this->athlete->fresh()->sms_reminders_opt_in)->toBeFalse()
        ->and($this->athlete->fresh()->payment_reminder_sent_at)->toBeNull();
});

test('staff can send a reminder right away', function () {
    fakeTwilio();
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create()->assignRole('admin');
    AthleteVisit::factory()->for($this->athlete)->create(['checked_in_at' => now(), 'amount' => 50]);

    Livewire::actingAs($staff)
        ->test('pages::athletes.show', ['athlete' => $this->athlete])
        ->call('sendReminder');

    Http::assertSentCount(1);
});

test('the reminder button does nothing without consent or while texting is not set up', function () {
    fakeTwilio();
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create()->assignRole('admin');
    AthleteVisit::factory()->for($this->athlete)->create(['amount' => 50]);

    $this->athlete->update(['sms_reminders_opt_in' => false]);
    Livewire::actingAs($staff)->test('pages::athletes.show', ['athlete' => $this->athlete])
        ->assertSee('has not agreed to text reminders')
        ->call('sendReminder');

    $this->athlete->update(['sms_reminders_opt_in' => true]);
    config(['services.twilio.sid' => null]);
    Livewire::actingAs($staff)->test('pages::athletes.show', ['athlete' => $this->athlete])
        ->assertSee('Text messaging is not set up yet')
        ->call('sendReminder');

    Http::assertNothingSent();
});
