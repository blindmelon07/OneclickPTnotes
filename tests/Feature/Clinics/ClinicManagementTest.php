<?php

use App\Models\Clinic;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('staff can view the clinics page', function () {
    $user = User::factory()->create();
    $clinic = Clinic::factory()->create();

    $this->actingAs($user)
        ->get(route('clinics.index'))
        ->assertOk()
        ->assertSee($clinic->name)
        ->assertSee($clinic->fax)
        ->assertSee($clinic->email)
        ->assertDontSee('Visits');
});

test('admins can create, edit and delete a clinic', function () {
    $admin = User::factory()->create()->assignRole('admin');

    $component = Livewire::actingAs($admin)
        ->test('pages::clinics.index')
        ->call('create')
        ->set('name', 'Main Street Clinic')
        ->set('address', '12 Main St')
        ->set('phone', '555-123-4567')
        ->set('fax', '555-123-9999')
        ->set('email', 'main@example.com')
        ->call('save')
        ->assertHasNoErrors();

    $clinic = Clinic::sole();
    expect($clinic->name)->toBe('Main Street Clinic');
    expect($clinic->address)->toBe('12 Main St');
    expect($clinic->fax)->toBe('555-123-9999');
    expect($clinic->email)->toBe('main@example.com');

    $component->call('edit', $clinic->id)
        ->assertSet('fax', '555-123-9999')
        ->assertSet('email', 'main@example.com')
        ->set('name', 'Downtown Clinic')
        ->set('address', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($clinic->fresh()->name)->toBe('Downtown Clinic');
    expect($clinic->fresh()->address)->toBeNull();

    $component->call('delete', $clinic->id);

    expect(Clinic::count())->toBe(0);
});

test('users without patients.manage cannot save a clinic', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::clinics.index')
        ->set('name', 'Main Street Clinic')
        ->call('save')
        ->assertForbidden();

    expect(Clinic::count())->toBe(0);
});

test('deleting a clinic keeps its visits but clears their clinic', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $clinic = Clinic::factory()->create();
    $visit = Visit::factory()->create(['clinic_id' => $clinic->id]);

    Livewire::actingAs($admin)
        ->test('pages::clinics.index')
        ->call('delete', $clinic->id);

    expect($visit->fresh())->not->toBeNull();
    expect($visit->fresh()->clinic_id)->toBeNull();
});

test('a visit can be scheduled at a clinic', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $clinic = Clinic::factory()->create();
    $patient = Patient::factory()->create();

    Livewire::actingAs($admin)
        ->test('pages::patients.show', ['patient' => $patient])
        ->set('visitScheduledAt', now()->addDay()->format('Y-m-d\TH:i'))
        ->set('visitClinicId', $clinic->id)
        ->call('scheduleVisit')
        ->assertHasNoErrors();

    expect($patient->visits()->sole()->clinic_id)->toBe($clinic->id);
});

test('the calendar can be filtered to one clinic', function () {
    $user = User::factory()->create();
    $mainStreet = Clinic::factory()->create();
    $downtown = Clinic::factory()->create();

    $mainStreetVisit = Visit::factory()->create([
        'therapist_id' => $user->id,
        'clinic_id' => $mainStreet->id,
        'scheduled_at' => '2026-08-19 10:00:00',
    ]);
    Visit::factory()->create([
        'therapist_id' => $user->id,
        'clinic_id' => $downtown->id,
        'scheduled_at' => '2026-08-19 11:00:00',
    ]);

    $component = Livewire::actingAs($user)
        ->test('pages::calendar')
        ->set('month', '2026-08');

    expect($component->get('visits'))->toHaveCount(2);

    $component->set('clinicId', $mainStreet->id);

    expect($component->get('visits'))->toHaveCount(1);
    expect($component->get('visits')->first()->is($mainStreetVisit))->toBeTrue();

    $component->set('clinicId', null);

    expect($component->get('visits'))->toHaveCount(2);
});

test('a clinic email must be a valid address', function () {
    $admin = User::factory()->create()->assignRole('admin');

    Livewire::actingAs($admin)
        ->test('pages::clinics.index')
        ->set('name', 'Main Street Clinic')
        ->set('email', 'not-an-email')
        ->call('save')
        ->assertHasErrors(['email' => 'email']);

    expect(Clinic::count())->toBe(0);
});
