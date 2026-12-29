<?php

use App\Models\Athlete;
use App\Models\AthleteNote;
use App\Models\AthleteVisit;
use App\Models\Clinic;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->staff = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
});

test('users without the athletes permission are forbidden', function () {
    $user = User::factory()->create()->assignRole('staff');
    $visit = AthleteVisit::factory()->create();

    $this->actingAs($user)->get(route('athletes.index'))->assertForbidden();
    $this->actingAs($user)->get(route('athletes.board'))->assertForbidden();
    $this->actingAs($user)->get(route('athletes.create'))->assertForbidden();
    $this->actingAs($user)->get(route('athletes.show', $visit->athlete))->assertForbidden();
    $this->actingAs($user)->get(route('athletes.edit', $visit->athlete))->assertForbidden();

    Livewire::actingAs($user)->test('athlete-visit-notes', ['visitId' => $visit->id])->assertForbidden();
});

test('staff can open every athlete page', function () {
    $visit = AthleteVisit::factory()->create();

    $this->actingAs($this->staff)->get(route('athletes.index'))->assertOk()->assertSee($visit->athlete->name);
    $this->actingAs($this->staff)->get(route('athletes.board'))->assertOk()->assertSee($visit->athlete->name);
    $this->actingAs($this->staff)->get(route('athletes.create'))->assertOk();
    $this->actingAs($this->staff)->get(route('athletes.show', $visit->athlete))->assertOk();
    $this->actingAs($this->staff)->get(route('athletes.edit', $visit->athlete))->assertOk();
});

test('staff register an athlete', function () {
    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit')
        ->set('form.first_name', 'Jordan')
        ->set('form.last_name', 'Lee')
        ->set('form.sport', 'Track')
        ->set('form.session_rate', '50')
        ->set('form.sms_reminders_opt_in', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('athletes.show', Athlete::sole()));

    $athlete = Athlete::sole();

    expect($athlete->name)->toBe('Jordan Lee')
        ->and($athlete->session_rate)->toBe('50.00')
        ->and($athlete->status)->toBe(Athlete::STATUS_ACTIVE)
        ->and($athlete->phone)->toBeNull()
        ->and($athlete->sms_reminders_opt_in)->toBeTrue()
        ->and($athlete->created_by)->toBe($this->staff->id);
});

test('registration needs a name and a valid rate', function () {
    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit')
        ->set('form.session_rate', '-5')
        ->set('form.email', 'nope')
        ->call('save')
        ->assertHasErrors(['form.first_name' => 'required', 'form.last_name' => 'required', 'form.session_rate' => 'min', 'form.email' => 'email']);

    expect(Athlete::count())->toBe(0);
});

test('editing an athlete keeps the price of past sessions', function () {
    $athlete = Athlete::factory()->create(['session_rate' => 50]);
    $visit = $athlete->checkIn($this->staff);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit', ['athlete' => $athlete])
        ->assertSet('form.first_name', $athlete->first_name)
        ->set('form.last_name', 'Lee')
        ->set('form.session_rate', '75')
        ->call('save')
        ->assertHasNoErrors();

    expect($athlete->fresh()->session_rate)->toBe('75.00')
        ->and($visit->fresh()->amount)->toBe('50.00');
});

test('the board shows only the athletes picked from the list', function () {
    $training = Athlete::factory()->create(['name' => 'Training Tina', 'session_rate' => 40]);
    Athlete::factory()->create(['name' => 'Absent Adam']);

    $board = Livewire::actingAs($this->staff)
        ->test('pages::athletes.board')
        ->call('add', $training->id)
        ->call('add', $training->id);

    $visit = AthleteVisit::sole();

    expect($board->get('sessions')->pluck('athlete.name')->all())->toBe(['Training Tina'])
        ->and($board->get('available')->pluck('name')->all())->toBe(['Absent Adam'])
        ->and($visit->amount)->toBe('40.00')
        ->and($visit->checked_in_by)->toBe($this->staff->id);

    $board->call('finish', $visit->id);

    expect($board->get('sessions'))->toBeEmpty()
        ->and($visit->fresh()->checked_out_at)->not->toBeNull();
});

test('a session left open overnight drops off the board at clinic midnight', function () {
    // 11 PM on Jan 10 in Los Angeles is already Jan 11 in UTC.
    $this->travelTo('2026-01-11 07:00:00');
    AthleteVisit::factory()->create(['checked_in_at' => '2026-01-11 01:00:00']);

    expect(AthleteVisit::query()->onBoard()->count())->toBe(1);

    $this->travelTo('2026-01-11 08:30:00');

    expect(AthleteVisit::query()->onBoard()->count())->toBe(0);
});

test('the board can be limited to one clinic', function () {
    [$downtown, $lynwood] = Clinic::factory()->count(2)->create();
    $athlete = Athlete::factory()->create();

    $board = Livewire::actingAs($this->staff)
        ->test('pages::athletes.board')
        ->set('clinicId', (string) $downtown->id)
        ->call('add', $athlete->id);

    expect(AthleteVisit::sole()->clinic_id)->toBe($downtown->id)
        ->and($board->get('sessions'))->toHaveCount(1);

    $board->set('clinicId', (string) $lynwood->id);

    expect($board->get('sessions'))->toBeEmpty();
});

test('inactive athletes cannot be added to the board', function () {
    $athlete = Athlete::factory()->create(['status' => Athlete::STATUS_INACTIVE]);

    $board = Livewire::actingAs($this->staff)->test('pages::athletes.board');

    expect($board->get('available'))->toBeEmpty()
        ->and(fn () => $board->call('add', $athlete->id))->toThrow(ModelNotFoundException::class);
});

test('a mistaken check-in can be removed but not once it has notes or a payment', function () {
    $mistake = AthleteVisit::factory()->create();
    $noted = AthleteVisit::factory()->has(AthleteNote::factory(), 'notes')->create();
    $paid = AthleteVisit::factory()->create(['paid_at' => now()]);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.board')
        ->call('remove', $mistake->id)
        ->call('remove', $noted->id)
        ->call('remove', $paid->id);

    expect(AthleteVisit::pluck('id')->all())->toBe([$noted->id, $paid->id]);
});

test('progress notes are saved to the session', function () {
    $visit = AthleteVisit::factory()->create();

    Livewire::actingAs($this->staff)
        ->test('athlete-visit-notes', ['visitId' => $visit->id])
        ->call('add')
        ->assertHasErrors(['body' => 'required'])
        ->set('activity', 'Treadmill')
        ->set('body', '10 mins at 6 mph')
        ->call('add')
        ->assertHasNoErrors()
        ->assertSet('body', '')
        ->assertSee('10 mins at 6 mph');

    $note = $visit->notes()->sole();

    expect($note->activity)->toBe('Treadmill')
        ->and($note->created_by)->toBe($this->staff->id);

    $this->actingAs($this->staff)->get(route('athletes.show', $visit->athlete))->assertSee('10 mins at 6 mph');
});

test('payments are tracked per session', function () {
    $athlete = Athlete::factory()->create();
    [$first, $second] = AthleteVisit::factory()->for($athlete)->count(2)->create(['amount' => 50]);
    AthleteVisit::factory()->for($athlete)->create(['amount' => 0]);

    $page = Livewire::actingAs($this->staff)->test('pages::athletes.show', ['athlete' => $athlete]);

    expect($page->get('balance'))->toBe(100.0);

    $page->call('togglePaid', $first->id);
    expect($page->get('balance'))->toBe(50.0);

    $page->call('togglePaid', $first->id);
    expect($page->get('balance'))->toBe(100.0);

    $page->call('markAllPaid');
    expect($page->get('balance'))->toBe(0.0)
        ->and($second->fresh()->paid_at)->not->toBeNull();
});

test('the list can show only athletes who owe', function () {
    AthleteVisit::factory()->for(Athlete::factory()->create(['name' => 'Owing Olga']))->create(['amount' => 50]);
    AthleteVisit::factory()->for(Athlete::factory()->create(['name' => 'Paid Pete']))->create(['paid_at' => now()]);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.index')
        ->assertSee('Paid Pete')
        ->set('filter', 'owing')
        ->assertSee('Owing Olga')
        ->assertDontSee('Paid Pete');
});
