<?php

use App\Concerns\HasPatientCategoryFields;
use App\Models\CoverageOption;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Patients')] class extends Component {
    use HasPatientCategoryFields, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $careSettingFilter = '';

    public string $agencyFilter = '';

    public string $clinicFilter = '';

    public string $coverageTypeFilter = '';

    public string $coverageOptionFilter = '';

    public string $name = '';

    public string $phone = '';

    public string $diagnosis = '';

    public ?int $doctor_id = null;

    public ?int $pt_assistant_id = null;

    public ?int $approved_visits = null;

    public string $status = Patient::STATUS_ACTIVE;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Narrower filters only make sense under the choice above them, so a new
     * choice clears whatever was picked below it.
     */
    public function updatedCareSettingFilter(): void
    {
        $this->reset(['agencyFilter', 'clinicFilter', 'coverageTypeFilter', 'coverageOptionFilter']);
        $this->resetPage();
    }

    public function updatedAgencyFilter(): void
    {
        $this->resetPage();
    }

    public function updatedClinicFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCoverageTypeFilter(): void
    {
        $this->reset('coverageOptionFilter');
        $this->resetPage();
    }

    public function updatedCoverageOptionFilter(): void
    {
        $this->resetPage();
    }

    public function createPatient(): void
    {
        abort_unless(auth()->user()->can('patients.manage'), 403);

        $this->addPendingCoverageOption();

        $validated = $this->validate([
            ...$this->categoryRules(),
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'diagnosis' => ['nullable', 'string', 'max:255'],
            'doctor_id' => ['nullable', 'exists:doctors,id'],
            'pt_assistant_id' => ['nullable', 'exists:users,id'],
            'approved_visits' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', 'in:'.implode(',', Patient::statuses())],
        ], attributes: $this->categoryAttributeNames());

        if (auth()->user()->isRestrictedToAssignedPatients()) {
            $validated['pt_assistant_id'] = auth()->id();
        }

        $validated = $this->withoutOtherCategoryDetails($validated);

        // An agency picked before switching to outpatient is hidden by then.
        if ($validated['care_setting'] === Patient::CARE_SETTING_OUTPATIENT) {
            $validated['home_health_agency_id'] = null;
            $validated['insurance_company_id'] = null;
        }

        // The assistant's share follows from the approved total; it can be
        // adjusted afterwards on the patient's own page.
        $validated['pta_visits'] = Patient::ptaVisitsForApprovedVisits($validated['approved_visits'] ?? null);

        $patient = Patient::create($validated);

        $this->reset(['name', 'care_setting', 'phone', 'diagnosis', 'doctor_id', 'insurance_company_id', 'home_health_agency_id', 'clinic_id', 'coverage_type', 'coverage_option_id', 'physical_therapist_id', 'pt_assistant_id', 'approved_visits']);
        $this->status = Patient::STATUS_ACTIVE;

        Flux::modal('create-patient')->close();

        $this->redirect(route('patients.show', $patient), navigate: true);
    }

    /**
     * @return Collection<int, Doctor>
     */
    #[Computed]
    public function doctors(): Collection
    {
        return Doctor::orderBy('name')->get();
    }

    /**
     * @return Collection<int, CoverageOption>
     */
    #[Computed]
    public function coverageFilterOptions(): Collection
    {
        return CoverageOption::where('coverage_type', $this->coverageTypeFilter)->orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function ptAssistants(): Collection
    {
        return User::havingRole(User::ROLE_PT_ASSISTANT)->orderBy('name')->get();
    }

    #[Computed]
    public function patients()
    {
        return Patient::query()
            ->visibleTo(auth()->user())
            ->with(['homeHealthAgency', 'physicalTherapist', 'ptAssistant', 'clinic', 'coverageOption'])
            ->when($this->search, fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
            ->when($this->careSettingFilter, fn ($query) => $query->where('care_setting', $this->careSettingFilter))
            ->when($this->agencyFilter, fn ($query) => $query->where('home_health_agency_id', $this->agencyFilter))
            ->when($this->clinicFilter, fn ($query) => $query->where('clinic_id', $this->clinicFilter))
            ->when($this->coverageTypeFilter, fn ($query) => $query->where('coverage_type', $this->coverageTypeFilter))
            ->when($this->coverageOptionFilter, fn ($query) => $query->where('coverage_option_id', $this->coverageOptionFilter))
            ->when($this->statusFilter, fn ($query) => $query->where('status', $this->statusFilter))
            ->orderBy('name')
            ->paginate(10);
    }
}; ?>

<section class="w-full">
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ __('Patients') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('All patients on service') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <flux:input wire:model.live.debounce.300ms="search" :placeholder="__('Search patients...')" icon="magnifying-glass" class="max-w-xs" />

        <flux:select wire:model.live="careSettingFilter" :placeholder="__('All categories')" class="max-w-48">
            <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
            @foreach (Patient::careSettingLabels() as $careSetting => $careSettingLabel)
                <flux:select.option :value="$careSetting">{{ __($careSettingLabel) }}</flux:select.option>
            @endforeach
        </flux:select>

        @if ($careSettingFilter === Patient::CARE_SETTING_HOME_HEALTH)
            <flux:select wire:key="agency-filter" wire:model.live="agencyFilter" :aria-label="__('Agency')" class="max-w-48">
                <flux:select.option value="">{{ __('All agencies') }}</flux:select.option>
                @foreach ($this->homeHealthAgencies as $hha)
                    <flux:select.option :value="$hha->id">{{ $hha->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @elseif ($careSettingFilter === Patient::CARE_SETTING_OUTPATIENT)
            <flux:select wire:key="clinic-filter" wire:model.live="clinicFilter" :aria-label="__('Clinic')" class="max-w-48">
                <flux:select.option value="">{{ __('All clinics') }}</flux:select.option>
                @foreach ($this->clinics as $clinic)
                    <flux:select.option :value="$clinic->id">{{ $clinic->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:key="coverage-filter" wire:model.live="coverageTypeFilter" :aria-label="__('Coverage')" class="max-w-48">
                <flux:select.option value="">{{ __('All coverage') }}</flux:select.option>
                @foreach (CoverageOption::typeLabels() as $coverageType => $coverageTypeLabel)
                    <flux:select.option :value="$coverageType">{{ __($coverageTypeLabel) }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($filterListLabel = CoverageOption::listLabel($coverageTypeFilter))
                <flux:select wire:key="coverage-option-filter-{{ $coverageTypeFilter }}" wire:model.live="coverageOptionFilter" :aria-label="__($filterListLabel)" class="max-w-48">
                    <flux:select.option value="">{{ __('All') }}</flux:select.option>
                    @foreach ($this->coverageFilterOptions as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        @endif

        <flux:select wire:model.live="statusFilter" :placeholder="__('All statuses')" class="max-w-48">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (Patient::statusLabels() as $statusOption => $statusLabel)
                <flux:select.option :value="$statusOption">{{ __($statusLabel) }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:spacer />

        @can('patients.manage')
            <flux:modal.trigger name="create-patient">
                <flux:button variant="primary" icon="plus">{{ __('New patient') }}</flux:button>
            </flux:modal.trigger>
        @endcan
    </div>

    <flux:table :paginate="$this->patients">
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Category') }}</flux:table.column>
            <flux:table.column>{{ __('Diagnosis') }}</flux:table.column>
            <flux:table.column>{{ __('HHA / Coverage') }}</flux:table.column>
            <flux:table.column>{{ __('PT / PT Assistant') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($this->patients as $patient)
                <flux:table.row :key="$patient->id">
                    <flux:table.cell variant="strong">
                        <flux:link :href="route('patients.show', $patient)" wire:navigate>{{ $patient->name }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ $patient->careSettingLabel() ?? '—' }}
                        @if ($patient->clinic)
                            <div class="text-xs text-zinc-500">{{ $patient->clinic->name }}</div>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $patient->diagnosis }}</flux:table.cell>
                    <flux:table.cell>{{ ($patient->isOutpatient() ? $patient->coverageLabel() : $patient->homeHealthAgency?->name) ?? '—' }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($patient->physicalTherapist)
                            <div>{{ __('PT: :name', ['name' => $patient->physicalTherapist->name]) }}</div>
                        @endif
                        @if ($patient->ptAssistant)
                            <div>{{ __('PTA: :name', ['name' => $patient->ptAssistant->name]) }}</div>
                        @endif
                        @if (! $patient->physicalTherapist && ! $patient->ptAssistant)
                            —
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$patient->statusColor()" size="sm">{{ $patient->statusLabel() }}</flux:badge>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:modal name="create-patient" class="md:w-[28rem]">
        <form wire:submit="createPatient" class="space-y-4">
            <flux:heading size="lg">{{ __('New patient') }}</flux:heading>

            <flux:input wire:model="name" :label="__('Name')" required autofocus />

            @include('pages.patients.category-fields')

            <flux:input wire:model="phone" :label="__('Phone')" />
            <flux:input wire:model="diagnosis" :label="__('Diagnosis')" />

            <flux:select wire:model.live="doctor_id" :label="__('Doctor')">
                <flux:select.option value="">{{ __('Select doctor') }}</flux:select.option>
                @foreach ($this->doctors as $doctor)
                    <flux:select.option :value="$doctor->id">{{ $doctor->name }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($care_setting === Patient::CARE_SETTING_HOME_HEALTH)
                <flux:select wire:key="physical-therapist" wire:model="physical_therapist_id" :label="__('PT')">
                    <flux:select.option value="">{{ __('Select PT') }}</flux:select.option>
                    @foreach ($this->physicalTherapists as $physicalTherapist)
                        <flux:select.option :value="$physicalTherapist->id">{{ $physicalTherapist->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="pt_assistant_id" :label="__('PT Assistant')">
                <flux:select.option value="">{{ __('Select PT Assistant') }}</flux:select.option>
                @foreach ($this->ptAssistants as $ptAssistant)
                    <flux:select.option :value="$ptAssistant->id">{{ $ptAssistant->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input
                wire:model="approved_visits"
                type="number"
                min="1"
                :label="$care_setting === Patient::CARE_SETTING_OUTPATIENT ? __('Total approved visits') : __('Total Approved visits by HHA')"
                :description="__('The first and last visit go to the assigned PT, or to the admin if there is none; the rest go to the PT Assistant.')"
            />

            <flux:select wire:model.live="status" :label="__('Status')">
                @foreach (Patient::statusLabels() as $statusOption => $statusLabel)
                    <flux:select.option :value="$statusOption">{{ __($statusLabel) }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex">
                <flux:spacer />
                <flux:button type="submit" variant="primary">{{ __('Create patient') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
