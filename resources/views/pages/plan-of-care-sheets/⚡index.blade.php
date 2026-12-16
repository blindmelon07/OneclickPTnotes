<?php

use App\Models\PlanOfCareSheet;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Plan of Care')] class extends Component {
    use WithPagination;

    public string $search = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('notes.manage'), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function planOfCareSheets()
    {
        return PlanOfCareSheet::query()
            ->with('createdBy')
            ->when($this->search, fn ($query) => $query->where(function ($query) {
                $query->where('patient_name', 'like', "%{$this->search}%")
                    ->orWhere('md_diagnosis', 'like', "%{$this->search}%")
                    ->orWhere('pt_diagnosis', 'like', "%{$this->search}%");
            }))
            ->latest()
            ->paginate(10);
    }
}; ?>

<section class="w-full">
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ __('Plan of Care') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('The itemized treatment sheet — tick the treatments, fill in the blanks, and print') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search patient or diagnosis')" class="max-w-64" />

        <flux:spacer />

        <flux:button variant="primary" icon="plus" :href="route('plan-of-care-sheets.create')" wire:navigate>
            {{ __('New plan of care') }}
        </flux:button>
    </div>

    <flux:table :paginate="$this->planOfCareSheets">
        <flux:table.columns>
            <flux:table.column>{{ __('Patient') }}</flux:table.column>
            <flux:table.column>{{ __('MD Dx') }}</flux:table.column>
            <flux:table.column>{{ __('PT Dx') }}</flux:table.column>
            <flux:table.column>{{ __('Prepared by') }}</flux:table.column>
            <flux:table.column>{{ __('Last updated') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->planOfCareSheets as $planOfCareSheet)
                <flux:table.row :key="$planOfCareSheet->id">
                    <flux:table.cell variant="strong">
                        <flux:link :href="route('plan-of-care-sheets.show', $planOfCareSheet)" wire:navigate>{{ $planOfCareSheet->patient_name }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell>{{ $planOfCareSheet->md_diagnosis }}</flux:table.cell>
                    <flux:table.cell>{{ $planOfCareSheet->pt_diagnosis }}</flux:table.cell>
                    <flux:table.cell>{{ $planOfCareSheet->createdBy?->name }}</flux:table.cell>
                    <flux:table.cell>{{ $planOfCareSheet->updated_at->format('M j, Y g:i A') }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5">{{ __('No plan of care sheets yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
