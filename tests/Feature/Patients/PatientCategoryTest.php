<?php

use App\Models\Clinic;
use App\Models\CoverageOption;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
});

test('an outpatient is saved with a clinic, coverage and a newly added company', function (string $type) {
    $clinic = Clinic::factory()->create();

    Livewire::actingAs($this->admin)
        ->test('pages::patients.index')
        ->set('name', 'Jane Doe')
        ->set('care_setting', Patient::CARE_SETTING_OUTPATIENT)
        ->set('clinic_id', $clinic->id)
        ->set('coverage_type', $type)
        ->assertSeeHtml(e(CoverageOption::listLabel($type)))
        ->set('new_coverage_option', '  Brand   New ')
        ->call('addCoverageOption')
        ->assertHasNoErrors()
        ->assertSet('new_coverage_option', '')
        ->assertSet('coverage_option_id', CoverageOption::sole()->id)
        ->assertSee('Brand New')
        ->call('createPatient')
        ->assertHasNoErrors();

    $patient = Patient::sole();

    expect($patient->clinic_id)->toBe($clinic->id);
    expect($patient->coverage_type)->toBe($type);
    expect($patient->coverageOption->name)->toBe('Brand New');
    expect($patient->coverageOption->coverage_type)->toBe($type);
})->with([
    CoverageOption::TYPE_WORKERS_COMP,
    CoverageOption::TYPE_HMO,
    CoverageOption::TYPE_PPO,
    CoverageOption::TYPE_PERSONAL_INJURY,
    CoverageOption::TYPE_SELF_PAY,
]);

test('an outpatient must be given coverage', function () {
    Livewire::actingAs($this->admin)
        ->test('pages::patients.index')
        ->set('name', 'Jane Doe')
        ->set('care_setting', Patient::CARE_SETTING_OUTPATIENT)
        ->call('createPatient')
        ->assertHasErrors('coverage_type');

    expect(Patient::count())->toBe(0);
});

test('medicare has no list to pick from', function () {
    Livewire::actingAs($this->admin)
        ->test('pages::patients.index')
        ->set('care_setting', Patient::CARE_SETTING_OUTPATIENT)
        ->set('coverage_type', CoverageOption::TYPE_MEDICARE)
        ->assertDontSee('Not on the list? Type it here')
        ->set('new_coverage_option', 'Anything')
        ->call('addCoverageOption')
        ->assertStatus(422);

    expect(CoverageOption::count())->toBe(0);
});

test('a name typed but not added is still saved with the patient', function () {
    Livewire::actingAs($this->admin)
        ->test('pages::patients.index')
        ->set('name', 'Jane Doe')
        ->set('care_setting', Patient::CARE_SETTING_OUTPATIENT)
        ->set('coverage_type', CoverageOption::TYPE_SELF_PAY)
        ->set('new_coverage_option', 'TikTok')
        ->call('createPatient')
        ->assertHasNoErrors();

    expect(Patient::sole()->coverageOption->name)->toBe('TikTok');
});

test('adding a name already on the list selects it instead of duplicating it', function () {
    $existing = CoverageOption::factory()->create(['name' => 'Regal']);

    Livewire::actingAs($this->admin)
        ->test('pages::patients.index')
        ->set('care_setting', Patient::CARE_SETTING_OUTPATIENT)
        ->set('coverage_type', CoverageOption::TYPE_HMO)
        ->set('new_coverage_option', 'REGAL')
        ->call('addCoverageOption')
        ->assertSet('coverage_option_id', $existing->id);

    expect(CoverageOption::count())->toBe(1);
});

test('each coverage type keeps its own list', function () {
    $hmo = CoverageOption::factory()->create();

    Livewire::actingAs($this->admin)
        ->test('pages::patients.index')
        ->set('name', 'Jane Doe')
        ->set('care_setting', Patient::CARE_SETTING_OUTPATIENT)
        ->set('coverage_type', CoverageOption::TYPE_HMO)
        ->assertSee($hmo->name)
        ->set('coverage_option_id', $hmo->id)
        ->set('coverage_type', CoverageOption::TYPE_PPO)
        ->assertSet('coverage_option_id', null)
        ->assertDontSee($hmo->name)
        ->set('coverage_option_id', $hmo->id)
        ->call('createPatient')
        ->assertHasErrors('coverage_option_id');
});

test('users without patients.manage cannot add to the lists', function () {
    Livewire::actingAs(User::factory()->create())
        ->test('pages::patients.index')
        ->set('coverage_type', CoverageOption::TYPE_HMO)
        ->set('new_coverage_option', 'Regal')
        ->call('addCoverageOption')
        ->assertForbidden();

    expect(CoverageOption::count())->toBe(0);
});

test('editing a patient loads their coverage, and home health clears it', function () {
    $hmo = CoverageOption::factory()->create();
    $patient = Patient::factory()->outpatient()->create([
        'clinic_id' => Clinic::factory(),
        'coverage_option_id' => $hmo->id,
        'coverage_type' => CoverageOption::TYPE_HMO,
    ]);

    Livewire::actingAs($this->admin)
        ->test('pages::patients.show', ['patient' => $patient])
        ->assertSet('coverage_option_id', $hmo->id)
        ->assertSet('visitClinicId', $patient->clinic_id)
        ->assertSee("HMO: {$hmo->name}")
        ->set('care_setting', Patient::CARE_SETTING_HOME_HEALTH)
        ->call('updatePatient')
        ->assertHasNoErrors();

    $patient->refresh();

    expect($patient->coverage_type)->toBeNull();
    expect($patient->coverage_option_id)->toBeNull();
    expect($patient->clinic_id)->toBeNull();
});

test('the roster can be narrowed by agency', function () {
    [$first, $second] = Patient::factory(2)->create();

    Livewire::actingAs($this->admin)
        ->test('pages::patients.index')
        ->set('careSettingFilter', Patient::CARE_SETTING_HOME_HEALTH)
        ->set('agencyFilter', (string) $first->home_health_agency_id)
        ->assertSee($first->name)
        ->assertDontSee($second->name);
});

test('the roster can be narrowed by clinic, coverage and where they found us', function () {
    $lynwood = Clinic::factory()->create();
    $tiktok = CoverageOption::factory()->create(['coverage_type' => CoverageOption::TYPE_SELF_PAY, 'name' => 'TikTok']);
    $facebook = CoverageOption::factory()->create(['coverage_type' => CoverageOption::TYPE_SELF_PAY, 'name' => 'Facebook']);

    $fromTiktok = Patient::factory()->outpatient()->create([
        'clinic_id' => $lynwood->id, 'coverage_type' => CoverageOption::TYPE_SELF_PAY, 'coverage_option_id' => $tiktok->id,
    ]);
    $fromFacebook = Patient::factory()->outpatient()->create([
        'clinic_id' => $lynwood->id, 'coverage_type' => CoverageOption::TYPE_SELF_PAY, 'coverage_option_id' => $facebook->id,
    ]);
    $medicare = Patient::factory()->outpatient()->create(['coverage_type' => CoverageOption::TYPE_MEDICARE]);

    Livewire::actingAs($this->admin)
        ->test('pages::patients.index')
        ->set('careSettingFilter', Patient::CARE_SETTING_OUTPATIENT)
        ->assertSee([$fromTiktok->name, $fromFacebook->name, $medicare->name])
        ->set('clinicFilter', (string) $lynwood->id)
        ->assertSee([$fromTiktok->name, $fromFacebook->name])
        ->assertDontSee($medicare->name)
        ->set('coverageTypeFilter', CoverageOption::TYPE_SELF_PAY)
        ->set('coverageOptionFilter', (string) $tiktok->id)
        ->assertSee($fromTiktok->name)
        ->assertDontSee($fromFacebook->name)
        ->set('careSettingFilter', '')
        ->assertSet('clinicFilter', '')
        ->assertSet('coverageOptionFilter', '')
        ->assertSee([$fromTiktok->name, $fromFacebook->name, $medicare->name]);
});

test('documents print outpatient coverage but not how a self pay patient found us', function () {
    $homeHealth = Patient::factory()->create();
    $hmo = CoverageOption::factory()->create(['name' => 'Regal']);
    $tiktok = CoverageOption::factory()->create(['coverage_type' => CoverageOption::TYPE_SELF_PAY]);

    $managed = Patient::factory()->outpatient()->make(['coverage_type' => CoverageOption::TYPE_HMO, 'coverage_option_id' => $hmo->id]);
    $selfPay = Patient::factory()->outpatient()->make(['coverage_type' => CoverageOption::TYPE_SELF_PAY, 'coverage_option_id' => $tiktok->id]);

    expect($homeHealth->insuranceLabel())->toBe($homeHealth->insuranceCompany->name);
    expect($managed->insuranceLabel())->toBe('HMO: Regal');
    expect($selfPay->insuranceLabel())->toBe('Self pay');
});

test('dropdowns start on a blank choice, which can also be picked to clear one', function () {
    $patient = Patient::factory()->create();

    Livewire::actingAs($this->admin)
        ->test('pages::patients.show', ['patient' => $patient])
        ->assertSee('Select HHA')
        ->assertDontSeeHtml('disabled selected class="placeholder"')
        ->set('home_health_agency_id', '')
        ->set('doctor_id', '')
        ->call('updatePatient')
        ->assertHasNoErrors();

    expect($patient->fresh()->home_health_agency_id)->toBeNull();
    expect($patient->fresh()->doctor_id)->toBeNull();
});
