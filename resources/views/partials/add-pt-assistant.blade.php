<flux:input.group>
    <flux:input wire:model="new_pt_assistant" wire:keydown.enter.prevent="addPtAssistant" :placeholder="__('Not on the list? Type their name')" :aria-label="__('Add a PT Assistant')" />
    <flux:button wire:click="addPtAssistant" icon="plus">{{ __('Add') }}</flux:button>
</flux:input.group>
<flux:error name="new_pt_assistant" />
