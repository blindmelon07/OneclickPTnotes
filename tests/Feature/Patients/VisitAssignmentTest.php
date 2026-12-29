<?php

use App\Models\CoverageOption;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('the number of visits can be set when creating a patient', function () {
    $admin = User::factory()->create()->assignRole('admin');

    Livewire::actingAs($admin)
        ->test('pages::patients.index')
        ->set('name', 'Bryan')
        ->set('care_setting', Patient::CARE_SETTING_HOME_HEALTH)
        ->set('approved_visits', 5)
        ->set('status', Patient::STATUS_ACTIVE)
        ->call('createPatient')
        ->assertHasNoErrors();

    expect(Patient::where('name', 'Bryan')->first()->approved_visits)->toBe(5);
});

test('the admin takes the first and last visit and the pt assistant the rest', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $ptAssistant = User::factory()->create()->assignRole('PT Assistant');
    $patient = Patient::factory()->create([
        'approved_visits' => 5,
        'pt_assistant_id' => $ptAssistant->id,
    ]);

    $component = Livewire::actingAs($admin)->test('pages::patients.show', ['patient' => $patient]);

    foreach (range(1, 5) as $sequence) {
        $component
            ->set('visitScheduledAt', now()->addDays($sequence)->format('Y-m-d\TH:i'))
            ->call('scheduleVisit')
            ->assertHasNoErrors();
    }

    $therapists = $patient->visits()->orderBy('scheduled_at')->pluck('therapist_id')->all();

    expect($therapists)->toBe([
        $admin->id,
        $ptAssistant->id,
        $ptAssistant->id,
        $ptAssistant->id,
        $admin->id,
    ]);
});

test('a single approved visit belongs to the admin, being both first and last', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $ptAssistant = User::factory()->create()->assignRole('PT Assistant');
    $patient = Patient::factory()->create([
        'approved_visits' => 1,
        'pt_assistant_id' => $ptAssistant->id,
    ]);

    expect($patient->therapistForVisitNumber(1)->id)->toBe($admin->id);
});

test('with no visit count set only the first visit falls to the admin', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $ptAssistant = User::factory()->create()->assignRole('PT Assistant');
    $patient = Patient::factory()->create([
        'approved_visits' => null,
        'pt_assistant_id' => $ptAssistant->id,
    ]);

    expect($patient->therapistForVisitNumber(1)->id)->toBe($admin->id);
    expect($patient->therapistForVisitNumber(2)->id)->toBe($ptAssistant->id);
    expect($patient->therapistForVisitNumber(99)->id)->toBe($ptAssistant->id);
});

test('a patient with no pt assistant falls back to the scheduling user for middle visits', function () {
    User::factory()->create()->assignRole('admin');
    $scheduler = User::factory()->create()->assignRole('staff');
    $patient = Patient::factory()->create(['approved_visits' => 3, 'pt_assistant_id' => null]);

    $patient->visits()->create([
        'therapist_id' => $scheduler->id,
        'visit_type' => 'fu',
        'scheduled_at' => now()->addDay(),
    ]);

    Livewire::actingAs($scheduler)
        ->test('pages::patients.show', ['patient' => $patient])
        ->set('visitScheduledAt', now()->addDays(2)->format('Y-m-d\TH:i'))
        ->call('scheduleVisit')
        ->assertHasNoErrors();

    expect($patient->visits()->orderBy('scheduled_at')->pluck('therapist_id')->last())->toBe($scheduler->id);
});

test('the patient page shows the visit counts', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $ptAssistant = User::factory()->create()->assignRole('PT Assistant');
    $patient = Patient::factory()->create([
        'approved_visits' => 5,
        'pt_assistant_id' => $ptAssistant->id,
    ]);

    $component = Livewire::actingAs($admin)->test('pages::patients.show', ['patient' => $patient]);

    $component->assertSet('visitProgress.approved', 5)
        ->assertSet('visitProgress.scheduled', 0)
        ->assertSet('visitProgress.remaining', 5);

    $component
        ->set('visitScheduledAt', now()->addDay()->format('Y-m-d\TH:i'))
        ->call('scheduleVisit')
        ->assertSet('visitProgress.scheduled', 1)
        ->assertSet('visitProgress.remaining', 4);
});

test('scheduling past the approved count reports zero remaining', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $patient = Patient::factory()->create(['approved_visits' => 1]);

    Livewire::actingAs($admin)
        ->test('pages::patients.show', ['patient' => $patient])
        ->set('visitScheduledAt', now()->addDay()->format('Y-m-d\TH:i'))
        ->call('scheduleVisit')
        ->set('visitScheduledAt', now()->addDays(2)->format('Y-m-d\TH:i'))
        ->call('scheduleVisit')
        ->assertSet('visitProgress.scheduled', 2)
        ->assertSet('visitProgress.remaining', 0)
        ->assertSee('Over approved count');
});

test('each upcoming visit is numbered within the course', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $patient = Patient::factory()->create(['approved_visits' => 3]);

    $component = Livewire::actingAs($admin)->test('pages::patients.show', ['patient' => $patient]);

    foreach (range(1, 3) as $day) {
        $component->set('visitScheduledAt', now()->addDays($day)->format('Y-m-d\TH:i'))->call('scheduleVisit');
    }

    expect(array_values($component->get('visitNumbers')))->toBe([1, 2, 3]);
});

test('a home health patient is given both a pt and a pt assistant', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $pt = User::factory()->create()->assignRole('PT');
    $ptAssistant = User::factory()->create()->assignRole('PT Assistant');
    $biller = User::factory()->create()->assignRole('Biller');

    $component = Livewire::actingAs($admin)
        ->test('pages::patients.index')
        ->assertDontSee('Select PT</option>', false)
        ->set('name', 'Bryan')
        ->set('care_setting', Patient::CARE_SETTING_HOME_HEALTH)
        ->assertSee('Select PT</option>', false);

    expect($component->get('physicalTherapists')->modelKeys())->toEqualCanonicalizing([$admin->id, $pt->id]);

    $component
        ->set('physical_therapist_id', $pt->id)
        ->set('pt_assistant_id', $ptAssistant->id)
        ->call('createPatient')
        ->assertHasNoErrors();

    $patient = Patient::sole();

    expect($patient->physical_therapist_id)->toBe($pt->id);
    expect($patient->pt_assistant_id)->toBe($ptAssistant->id);

    $this->actingAs($admin)
        ->get(route('patients.index'))
        ->assertSee("PT: {$pt->name}")
        ->assertSee("PTA: {$ptAssistant->name}");
});

test('the assigned pt takes the first and last visit instead of the admin', function () {
    User::factory()->create()->assignRole('admin');
    $pt = User::factory()->create()->assignRole('PT');
    $ptAssistant = User::factory()->create()->assignRole('PT Assistant');
    $patient = Patient::factory()->create([
        'approved_visits' => 3,
        'physical_therapist_id' => $pt->id,
        'pt_assistant_id' => $ptAssistant->id,
    ]);

    expect($patient->therapistForVisitNumber(1)->id)->toBe($pt->id);
    expect($patient->therapistForVisitNumber(2)->id)->toBe($ptAssistant->id);
    expect($patient->therapistForVisitNumber(3)->id)->toBe($pt->id);
});

test('moving a patient to outpatient clears the pt but keeps the pt assistant', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $ptAssistant = User::factory()->create()->assignRole('PT Assistant');
    $patient = Patient::factory()->create([
        'physical_therapist_id' => $admin->id,
        'pt_assistant_id' => $ptAssistant->id,
    ]);

    Livewire::actingAs($admin)
        ->test('pages::patients.show', ['patient' => $patient])
        ->assertSet('physical_therapist_id', $admin->id)
        ->set('care_setting', Patient::CARE_SETTING_OUTPATIENT)
        ->set('coverage_type', CoverageOption::TYPE_MEDICARE)
        ->call('updatePatient')
        ->assertHasNoErrors();

    expect($patient->fresh()->physical_therapist_id)->toBeNull();
    expect($patient->fresh()->pt_assistant_id)->toBe($ptAssistant->id);
});

test('a restricted pt assistant cannot change the assigned pt', function () {
    $pt = User::factory()->create()->assignRole('PT');
    $ptAssistant = User::factory()->create()->assignRole('PT Assistant');
    $patient = Patient::factory()->create(['physical_therapist_id' => $pt->id, 'pt_assistant_id' => $ptAssistant->id]);

    Livewire::actingAs($ptAssistant)
        ->test('pages::patients.show', ['patient' => $patient])
        ->set('physical_therapist_id', $ptAssistant->id)
        ->call('updatePatient')
        ->assertHasNoErrors();

    expect($patient->fresh()->physical_therapist_id)->toBe($pt->id);
});

test('a pt limited to their own caseload sees the patients they are the pt for', function () {
    Role::findByName('PT')->givePermissionTo(User::RESTRICT_OWN_CASELOAD);
    $pt = User::factory()->create()->assignRole('PT');
    $mine = Patient::factory()->create(['physical_therapist_id' => $pt->id]);
    $theirs = Patient::factory()->create();

    $this->actingAs($pt)
        ->get(route('patients.index'))
        ->assertSee($mine->name)
        ->assertDontSee($theirs->name);

    $this->get(route('patients.show', $mine))->assertOk();
    $this->get(route('patients.show', $theirs))->assertForbidden();
});

test('a pt assistant can be added by name from the patient form', function () {
    $admin = User::factory()->create()->assignRole('admin');

    Livewire::actingAs($admin)
        ->test('pages::patients.index')
        ->set('name', 'Bryan')
        ->set('care_setting', Patient::CARE_SETTING_HOME_HEALTH)
        ->set('new_pt_assistant', '  Maria   Santos ')
        ->call('addPtAssistant')
        ->assertHasNoErrors()
        ->assertSet('new_pt_assistant', '')
        ->assertSee('Maria Santos')
        ->call('createPatient')
        ->assertHasNoErrors();

    $ptAssistant = Patient::sole()->ptAssistant;

    expect($ptAssistant->name)->toBe('Maria Santos');
    expect($ptAssistant->hasRole('PT Assistant'))->toBeTrue();
    expect($ptAssistant->hasLogin())->toBeFalse();
});

test('a pt assistant typed but not added is saved when editing a patient', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $patient = Patient::factory()->create();

    Livewire::actingAs($admin)
        ->test('pages::patients.show', ['patient' => $patient])
        ->set('new_pt_assistant', 'Maria Santos')
        ->call('updatePatient')
        ->assertHasNoErrors();

    expect($patient->fresh()->ptAssistant->name)->toBe('Maria Santos');
});

test('adding a pt assistant already on the list selects them', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $existing = User::factory()->create(['name' => 'Maria Santos'])->assignRole('PT Assistant');

    Livewire::actingAs($admin)
        ->test('pages::patients.index')
        ->set('new_pt_assistant', 'maria santos')
        ->call('addPtAssistant')
        ->assertSet('pt_assistant_id', $existing->id);

    expect(User::count())->toBe(2);
});

test('staff who cannot assign a pt assistant cannot add one', function (?string $role) {
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role);
    }

    Livewire::actingAs($user)
        ->test('pages::patients.index')
        ->set('new_pt_assistant', 'Maria Santos')
        ->call('addPtAssistant')
        ->assertForbidden();

    expect(User::count())->toBe(1);
})->with([null, 'PT Assistant']);
