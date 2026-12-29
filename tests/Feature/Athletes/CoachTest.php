<?php

use App\Models\Athlete;
use App\Models\Coach;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->staff = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
});

test('the coaches page needs the athletes permission', function () {
    $coach = Coach::factory()->create();

    $this->actingAs(User::factory()->create()->assignRole('staff'))->get(route('athletes.coaches'))->assertForbidden();
    $this->actingAs($this->staff)->get(route('athletes.coaches'))->assertOk()->assertSee($coach->name);
});

/** The registration form with everything required already filled in. */
function athleteForm(User $staff): Testable
{
    return Livewire::actingAs($staff)
        ->test('pages::athletes.edit')
        ->set('form.first_name', 'Jordan')
        ->set('form.last_name', 'Lee')
        ->set('form.session_rate', '50');
}

test('two new coaches are added while registering an athlete', function () {
    athleteForm($this->staff)
        ->set('coachSlots.0.id', 'new')
        ->set('coachSlots.0.name', '  Pat   Rivera ')
        ->set('coachSlots.0.phone', '555-111-2222')
        ->set('coachSlots.0.email', 'pat@example.com')
        ->set('coachSlots.1.id', 'new')
        ->set('coachSlots.1.name', 'Alex Moreno')
        ->call('save')
        ->assertHasNoErrors();

    $coaches = Athlete::sole()->coaches;

    expect($coaches->pluck('name')->all())->toBe(['Pat Rivera', 'Alex Moreno'])
        ->and($coaches[0]->phone)->toBe('555-111-2222')
        ->and($coaches[0]->email)->toBe('pat@example.com')
        ->and(Activity::where('description', 'coaches updated')->count())->toBe(1);
});

test('retyping a listed coach reuses them and keeps their contact details', function () {
    $coach = Coach::factory()->create(['name' => 'Pat Rivera', 'phone' => '555-111-2222']);

    athleteForm($this->staff)
        ->set('coachSlots.0.id', 'new')
        ->set('coachSlots.0.name', 'pat rivera')
        ->call('save')
        ->assertHasNoErrors();

    expect(Coach::sole()->phone)->toBe('555-111-2222')
        ->and(Athlete::sole()->coaches->sole()->id)->toBe($coach->id);
});

test('picking a coach fills in their details, which can be corrected', function () {
    $coach = Coach::factory()->create(['phone' => '555-111-2222', 'email' => 'old@example.com']);

    athleteForm($this->staff)
        ->set('coachSlots.0.id', (string) $coach->id)
        ->assertSet('coachSlots.0.phone', '555-111-2222')
        ->assertSet('coachSlots.0.email', 'old@example.com')
        ->set('coachSlots.0.email', 'new@example.com')
        ->call('save')
        ->assertHasNoErrors();

    expect($coach->fresh()->email)->toBe('new@example.com');
});

test('coaches can be swapped and cleared', function () {
    [$first, $second] = Coach::factory()->count(2)->create();
    $athlete = Athlete::factory()->create();
    $athlete->coaches()->sync([$first->id => ['slot' => 1], $second->id => ['slot' => 2]]);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit', ['athlete' => $athlete])
        ->assertSet('coachSlots.0.id', (string) $first->id)
        ->set('coachSlots.0.id', (string) $second->id)
        ->set('coachSlots.1.id', (string) $first->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($athlete->coaches()->pluck('coaches.id')->all())->toBe([$second->id, $first->id]);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.edit', ['athlete' => $athlete->fresh()])
        ->set('coachSlots.0.id', '')
        ->set('coachSlots.1.id', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($athlete->coaches()->count())->toBe(0);
});

test('a new coach needs a name and a picked coach must exist', function () {
    athleteForm($this->staff)
        ->set('coachSlots.0.id', 'new')
        ->set('coachSlots.1.id', '999')
        ->assertSet('coachSlots.1.id', '')
        ->call('save')
        ->assertHasErrors(['coachSlots.0.name' => 'required_if']);

    expect(Athlete::count())->toBe(0);
});

test('athletes sort by name and by coach, with no coach last', function () {
    Athlete::factory()->hasAttached(Coach::factory()->state(['name' => 'Zed']))->create(['name' => 'Avery']);
    Athlete::factory()->hasAttached(Coach::factory()->state(['name' => 'Yan']))->create(['name' => 'Blake']);
    Athlete::factory()->create(['name' => 'Casey']);

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.index')
        ->assertSeeInOrder(['Avery', 'Blake', 'Casey'])
        ->call('sort', 'name')
        ->assertSeeInOrder(['Casey', 'Blake', 'Avery'])
        ->call('sort', 'coach')
        ->assertSeeInOrder(['Blake', 'Avery', 'Casey'])
        ->call('sort', 'coach')
        ->assertSeeInOrder(['Avery', 'Blake', 'Casey'])
        ->call('sort', 'password')
        ->assertOk();
});

test('the athlete list can show one coach, including inactive athletes', function () {
    $coach = Coach::factory()->create();
    Athlete::factory()->hasAttached($coach)->create(['name' => 'Avery']);
    Athlete::factory()->hasAttached($coach)->create(['name' => 'Blake', 'status' => Athlete::STATUS_INACTIVE]);
    Athlete::factory()->create(['name' => 'Casey']);

    $this->actingAs($this->staff)
        ->get(route('athletes.index', ['coach' => $coach->id, 'show' => 'all']))
        ->assertOk()
        ->assertSee('Avery')
        ->assertSee('Blake')
        ->assertDontSee('Casey');
});

test('coaches are listed with their athletes and can be searched and sorted', function () {
    Athlete::factory()->count(2)->hasAttached(Coach::factory()->create(['name' => 'Morgan']))->create();
    Athlete::factory()->hasAttached(Coach::factory()->create(['name' => 'Alex']))->create();

    Livewire::actingAs($this->staff)
        ->test('pages::athletes.coaches')
        ->assertSeeInOrder(['Alex', 'Morgan'])
        ->call('sort', 'name')
        ->assertSeeInOrder(['Morgan', 'Alex'])
        ->call('sort', 'athletes')
        ->assertSeeInOrder(['Alex', 'Morgan'])
        ->set('search', 'morg')
        ->assertSee('Morgan')
        ->assertDontSee('Alex');
});

test('the training board shows the coach and links to registration', function () {
    $athlete = Athlete::factory()->hasAttached(Coach::factory()->create(['name' => 'Pat Rivera']))->create();
    $athlete->checkIn($this->staff);

    $this->actingAs($this->staff)
        ->get(route('athletes.board'))
        ->assertOk()
        ->assertSee('Coach Pat Rivera')
        ->assertSee(route('athletes.create'));
});
