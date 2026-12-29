@use(App\Models\Patient)

@unless (auth()->user()->isRestrictedToAssignedPatients())
    @if ($care_setting === Patient::CARE_SETTING_HOME_HEALTH)
        <flux:select wire:key="physical-therapist" wire:model="physical_therapist_id" :label="__('PT')">
            <flux:select.option value="">{{ __('Select PT') }}</flux:select.option>
            @foreach ($this->physicalTherapists as $physicalTherapist)
                <flux:select.option :value="$physicalTherapist->id">{{ $physicalTherapist->name }}</flux:select.option>
            @endforeach
        </flux:select>
    @endif

    <div wire:key="pt-assistant" class="space-y-2">
        <flux:select wire:model="pt_assistant_id" :label="__('PT Assistant')">
            <flux:select.option value="">{{ __('Select PT Assistant') }}</flux:select.option>
            @foreach ($this->ptAssistants as $ptAssistant)
                <flux:select.option :value="$ptAssistant->id">{{ $ptAssistant->name }}</flux:select.option>
            @endforeach
        </flux:select>

        @include('partials.add-pt-assistant')
    </div>
@endunless
