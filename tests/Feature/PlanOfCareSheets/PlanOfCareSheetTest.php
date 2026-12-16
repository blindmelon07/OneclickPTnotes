<?php

use App\Models\PlanOfCareSheet;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('users without notes permission are forbidden from plan of care sheets', function () {
    $user = User::factory()->create();
    $sheet = PlanOfCareSheet::factory()->create();

    $this->actingAs($user)->get(route('plan-of-care-sheets.index'))->assertForbidden();
    $this->actingAs($user)->get(route('plan-of-care-sheets.create'))->assertForbidden();
    $this->actingAs($user)->get(route('plan-of-care-sheets.show', $sheet))->assertForbidden();
    $this->actingAs($user)->get(route('plan-of-care-sheets.edit', $sheet))->assertForbidden();
    $this->actingAs($user)->get(route('plan-of-care-sheets.pdf', $sheet))->assertForbidden();
});

test('a pt assistant can see the plan of care pages', function () {
    $ptAssistant = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
    $sheet = PlanOfCareSheet::factory()->create(['patient_name' => 'Jane Doe']);

    $this->actingAs($ptAssistant)->get(route('plan-of-care-sheets.index'))->assertOk()->assertSee('Jane Doe');
    $this->actingAs($ptAssistant)->get(route('plan-of-care-sheets.create'))->assertOk()->assertSee('Calliet Neck');
    $this->actingAs($ptAssistant)->get(route('plan-of-care-sheets.show', $sheet))->assertOk();
    $this->actingAs($ptAssistant)->get(route('plan-of-care-sheets.edit', $sheet))->assertOk();
});

test('the index searches by patient and either diagnosis', function (string $search) {
    $ptAssistant = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
    PlanOfCareSheet::factory()->create(['patient_name' => 'Jane Doe', 'md_diagnosis' => 'Rotator cuff tear', 'pt_diagnosis' => 'Shoulder weakness']);
    PlanOfCareSheet::factory()->create(['patient_name' => 'Other Person']);

    Livewire::actingAs($ptAssistant)
        ->test('pages::plan-of-care-sheets.index')
        ->set('search', $search)
        ->assertSee('Jane Doe')
        ->assertDontSee('Other Person');
})->with(['Jane', 'Rotator', 'weakness']);

test('a plan of care sheet is created and unticked items are emptied', function () {
    $ptAssistant = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);

    Livewire::actingAs($ptAssistant)
        ->test('pages::plan-of-care-sheets.edit')
        ->set('data.patient_name', 'Jane Doe')
        ->set('data.md_diagnosis', 'Rotator cuff tear')
        ->set('data.pt_diagnosis', 'Shoulder weakness')
        ->set('data.payer_type', 'PPO')
        ->set('data.items.dumbbell.checked', true)
        ->set('data.items.dumbbell.lbs', '5')
        ->set('data.items.dumbbell.duration', "10'")
        ->set('data.items.pnf.checked', true)
        ->set('data.items.pnf.patterns', ['D1F', 'D2E'])
        ->set('data.items.web.color', 'green')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('plan-of-care-sheets.show', PlanOfCareSheet::sole()));

    $sheet = PlanOfCareSheet::sole();
    $items = $sheet->formData()['items'];

    expect($sheet->patient_name)->toBe('Jane Doe')
        ->and($sheet->md_diagnosis)->toBe('Rotator cuff tear')
        ->and($sheet->pt_diagnosis)->toBe('Shoulder weakness')
        ->and($sheet->created_by)->toBe($ptAssistant->id)
        ->and($items['dumbbell']['lbs'])->toBe('5')
        ->and($items['dumbbell']['duration'])->toBe("10'")
        ->and($items['pnf']['patterns'])->toBe(['D1F', 'D2E'])
        ->and($items['web']['color'])->toBe('');
});

test('patient name is required and choices must come from the sheet', function () {
    $ptAssistant = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);

    Livewire::actingAs($ptAssistant)
        ->test('pages::plan-of-care-sheets.edit')
        ->set('data.payer_type', 'CASH')
        ->set('data.items.web.checked', true)
        ->set('data.items.web.side', 'middle')
        ->set('data.items.pnf.checked', true)
        ->set('data.items.pnf.patterns', ['D9'])
        ->call('save')
        ->assertHasErrors([
            'data.patient_name' => 'required',
            'data.payer_type',
            'data.items.web.side',
            'data.items.pnf.patterns.0',
        ]);

    expect(PlanOfCareSheet::count())->toBe(0);
});

test('editing a plan of care sheet updates it in place', function () {
    $ptAssistant = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
    $sheet = PlanOfCareSheet::factory()->create();

    Livewire::actingAs($ptAssistant)
        ->test('pages::plan-of-care-sheets.edit', ['planOfCareSheet' => $sheet])
        ->assertSet('data.items.ube.mins', '10')
        ->set('data.items.ube.mins', '12')
        ->call('save')
        ->assertHasNoErrors();

    expect(PlanOfCareSheet::count())->toBe(1)
        ->and($sheet->fresh()->formData()['items']['ube']['mins'])->toBe('12');
});

test('item keys are unique across the sections', function () {
    $count = array_sum(array_map(fn (array $section): int => count($section['items']), PlanOfCareSheet::sections()));

    expect(PlanOfCareSheet::items())->toHaveCount($count);
});

test('the printed sheet fills in the blanks and circles the choices', function () {
    $sheet = PlanOfCareSheet::factory()->create();

    $html = view('pdf.plan-of-care-sheets.document', ['sheet' => $sheet, 'data' => $sheet->formData()])->render();

    expect($html)->toContain('box on"></span><strong>UBE:')
        ->toContain('box "></span><strong>Web:')
        ->toContain('circled">WORK COMP<')
        ->toContain('circled">HP<')
        ->toContain('lumbar')
        ->toContain('ES (G0283)');
});

test('the pdf downloads and fits on one page even when every item is ticked', function () {
    $ptAssistant = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
    $data = PlanOfCareSheet::factory()->make()->data;

    foreach (PlanOfCareSheet::items() as $key => $item) {
        $data['items'][$key]['checked'] = true;

        foreach (PlanOfCareSheet::parts($item['template']) as $part) {
            if ($part['type'] === 'blank') {
                $data['items'][$key][$part['name']] = PlanOfCareSheet::isShortBlank($part['name']) ? '10' : 'right shoulder';
            } elseif ($part['type'] === 'choice') {
                $data['items'][$key][$part['name']] = $part['multiple'] ? $part['options'] : $part['options'][0];
            }
        }
    }

    $sheet = PlanOfCareSheet::factory()->create(['patient_name' => 'Jane Doe', 'data' => $data]);

    $response = $this->actingAs($ptAssistant)
        ->get(route('plan-of-care-sheets.pdf', [$sheet, 'download' => 1]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="plan-of-care-jane-doe.pdf"');

    expect(preg_match_all('/\/Type\s*\/Page\b/', $response->getContent()))->toBe(1);
});

test('a plan of care sheet can be deleted', function () {
    $ptAssistant = User::factory()->create()->assignRole(User::ROLE_PT_ASSISTANT);
    $sheet = PlanOfCareSheet::factory()->create();

    Livewire::actingAs($ptAssistant)
        ->test('pages::plan-of-care-sheets.show', ['planOfCareSheet' => $sheet])
        ->call('delete')
        ->assertRedirect(route('plan-of-care-sheets.index'));

    expect(PlanOfCareSheet::count())->toBe(0);
});
