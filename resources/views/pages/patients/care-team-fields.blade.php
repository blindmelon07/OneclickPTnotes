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

        <flux:input.group>
            <flux:input wire:model="new_pt_assistant" wire:keydown.enter.prevent="addPtAssistant" :placeholder="__('Not on the list? Type their name')" :aria-label="__('Add a PT Assistant')" />
            <flux:button wire:click="addPtAssistant" icon="plus">{{ __('Add') }}</flux:button>
        </flux:input.group>
        <flux:error name="new_pt_assistant" />
    </div>
@endunless
