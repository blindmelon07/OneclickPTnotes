@use(App\Models\CoverageOption)
@use(App\Models\Patient)

<flux:select wire:model.live="care_setting" :label="__('Category')">
    <flux:select.option value="">{{ __('Select category') }}</flux:select.option>
    @foreach (Patient::careSettingLabels() as $careSetting => $careSettingLabel)
        <flux:select.option :value="$careSetting">{{ __($careSettingLabel) }}</flux:select.option>
    @endforeach
</flux:select>

@if ($care_setting === Patient::CARE_SETTING_HOME_HEALTH)
    <div wire:key="home-health-fields" class="space-y-4">
        <flux:select wire:model="home_health_agency_id" :label="__('Home health agency')">
            <flux:select.option value="">{{ __('Select HHA') }}</flux:select.option>
            @foreach ($this->homeHealthAgencies as $hha)
                <flux:select.option :value="$hha->id">{{ $hha->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model="insurance_company_id" :label="__('Insurance')">
            <flux:select.option value="">{{ __('Select insurance') }}</flux:select.option>
            @foreach ($this->insuranceCompanies as $insurance)
                <flux:select.option :value="$insurance->id">{{ $insurance->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>
@elseif ($care_setting === Patient::CARE_SETTING_OUTPATIENT)
    <div wire:key="outpatient-fields" class="space-y-4">
        <flux:select wire:model="clinic_id" :label="__('Clinic')">
            <flux:select.option value="">{{ __('Select clinic') }}</flux:select.option>
            @foreach ($this->clinics as $clinic)
                <flux:select.option :value="$clinic->id">{{ $clinic->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="coverage_type" :label="__('Coverage')">
            <flux:select.option value="">{{ __('Select coverage') }}</flux:select.option>
            @foreach (CoverageOption::typeLabels() as $coverageType => $coverageTypeLabel)
                <flux:select.option :value="$coverageType">{{ __($coverageTypeLabel) }}</flux:select.option>
            @endforeach
        </flux:select>

        @if ($listLabel = CoverageOption::listLabel($coverage_type))
            <div wire:key="coverage-options-{{ $coverage_type }}" class="space-y-2">
                <flux:select wire:model="coverage_option_id" :label="__($listLabel)">
                    <flux:select.option value="">{{ $this->coverageOptions->isEmpty() ? __('None yet, add one below') : __('Select from the list') }}</flux:select.option>
                    @foreach ($this->coverageOptions as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input.group>
                    <flux:input wire:model="new_coverage_option" wire:keydown.enter.prevent="addCoverageOption" :placeholder="__('Not on the list? Type it here')" :aria-label="__('Add to the list')" />
                    <flux:button wire:click="addCoverageOption" icon="plus">{{ __('Add') }}</flux:button>
                </flux:input.group>
                <flux:error name="new_coverage_option" />
            </div>
        @endif
    </div>
@endif
