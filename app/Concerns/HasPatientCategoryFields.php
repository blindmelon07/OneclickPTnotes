<?php

namespace App\Concerns;

use App\Models\Clinic;
use App\Models\CoverageOption;
use App\Models\HomeHealthAgency;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;

/**
 * The category and care team parts of the new and edit patient forms, rendered
 * by `category-fields.blade.php` and `care-team-fields.blade.php` in
 * `pages/patients`.
 */
trait HasPatientCategoryFields
{
    public string $care_setting = '';

    public ?int $home_health_agency_id = null;

    public ?int $insurance_company_id = null;

    public ?int $physical_therapist_id = null;

    public ?int $pt_assistant_id = null;

    public string $new_pt_assistant = '';

    public ?int $clinic_id = null;

    public ?string $coverage_type = null;

    public ?int $coverage_option_id = null;

    public string $new_coverage_option = '';

    /**
     * Each coverage type has its own list, so a choice never carries over.
     */
    public function updatedCoverageType(): void
    {
        $this->reset(['coverage_option_id', 'new_coverage_option']);
        $this->resetValidation(['coverage_type', 'coverage_option_id', 'new_coverage_option']);
    }

    /**
     * Add the typed name to the current coverage type's list and select it.
     */
    public function addCoverageOption(): void
    {
        abort_unless(auth()->user()->can('patients.manage'), 403);
        abort_if(CoverageOption::listLabel($this->coverage_type) === null, 422);

        $this->validate(
            ['new_coverage_option' => ['required', 'string', 'max:255']],
            attributes: ['new_coverage_option' => __('name')],
        );

        $this->coverage_option_id = CoverageOption::findOrAdd($this->coverage_type, $this->new_coverage_option)->id;
        $this->new_coverage_option = '';

        unset($this->coverageOptions);
    }

    /**
     * A name typed but never added with the button still counts on save.
     */
    protected function addPendingCoverageOption(): void
    {
        if ($this->care_setting === Patient::CARE_SETTING_OUTPATIENT
            && CoverageOption::listLabel($this->coverage_type) !== null
            && trim($this->new_coverage_option) !== '') {
            $this->addCoverageOption();
        }
    }

    /**
     * Add the typed name as a PT Assistant without a login, and select them.
     */
    public function addPtAssistant(): void
    {
        abort_unless(auth()->user()->can('patients.manage'), 403);
        abort_if(auth()->user()->isRestrictedToAssignedPatients(), 403);

        $this->validate(
            ['new_pt_assistant' => ['required', 'string', 'max:255']],
            attributes: ['new_pt_assistant' => __('name')],
        );

        $this->pt_assistant_id = User::findOrAddPtAssistant($this->new_pt_assistant)->id;
        $this->new_pt_assistant = '';

        unset($this->ptAssistants);
    }

    protected function addPendingPtAssistant(): void
    {
        if (trim($this->new_pt_assistant) !== '') {
            $this->addPtAssistant();
        }
    }

    /**
     * @return array<string, array<int, ValidationRule|string|object>>
     */
    protected function categoryRules(): array
    {
        return [
            'care_setting' => ['required', Rule::in(array_keys(Patient::careSettingLabels()))],
            'home_health_agency_id' => ['nullable', 'exists:home_health_agencies,id'],
            'insurance_company_id' => ['nullable', 'exists:insurance_companies,id'],
            'physical_therapist_id' => ['nullable', 'exists:users,id'],
            'pt_assistant_id' => ['nullable', 'exists:users,id'],
            'clinic_id' => ['nullable', 'exists:clinics,id'],
            'coverage_type' => [
                Rule::requiredIf($this->care_setting === Patient::CARE_SETTING_OUTPATIENT),
                'nullable',
                Rule::in(array_keys(CoverageOption::typeLabels())),
            ],
            'coverage_option_id' => [
                'nullable',
                Rule::exists('coverage_options', 'id')->where('coverage_type', $this->coverage_type),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function categoryAttributeNames(): array
    {
        return [
            'care_setting' => __('category'),
            'coverage_type' => __('coverage'),
        ];
    }

    /**
     * Drop what the other category's form hides: home health patients never
     * turn up under a clinic or coverage filter, and an outpatient's visits
     * never go to a PT nobody can see is assigned.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function withoutOtherCategoryDetails(array $validated): array
    {
        if ($validated['care_setting'] === Patient::CARE_SETTING_HOME_HEALTH) {
            $validated['clinic_id'] = null;
            $validated['coverage_type'] = null;
            $validated['coverage_option_id'] = null;
        } else {
            $validated['physical_therapist_id'] = null;
        }

        return $validated;
    }

    /**
     * @return Collection<int, CoverageOption>
     */
    #[Computed]
    public function coverageOptions(): Collection
    {
        return CoverageOption::where('coverage_type', $this->coverage_type)->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Clinic>
     */
    #[Computed]
    public function clinics(): Collection
    {
        return Clinic::orderBy('name')->get();
    }

    /**
     * @return Collection<int, HomeHealthAgency>
     */
    #[Computed]
    public function homeHealthAgencies(): Collection
    {
        return HomeHealthAgency::orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function physicalTherapists(): Collection
    {
        return User::physicalTherapists()->orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function ptAssistants(): Collection
    {
        return User::havingRole(User::ROLE_PT_ASSISTANT)->orderBy('name')->get();
    }

    /**
     * @return Collection<int, InsuranceCompany>
     */
    #[Computed]
    public function insuranceCompanies(): Collection
    {
        return InsuranceCompany::orderBy('name')->get();
    }
}
