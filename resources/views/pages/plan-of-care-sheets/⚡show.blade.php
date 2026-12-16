<?php

use App\Models\PlanOfCareSheet;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Plan of Care')] class extends Component {
    public PlanOfCareSheet $planOfCareSheet;

    public function mount(PlanOfCareSheet $planOfCareSheet): void
    {
        abort_unless(auth()->user()->can('notes.manage'), 403);

        $this->planOfCareSheet = $planOfCareSheet->load('createdBy');
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->can('notes.manage'), 403);

        $this->planOfCareSheet->delete();

        $this->redirect(route('plan-of-care-sheets.index'), navigate: true);
    }
}; ?>

<section class="w-full">
    <div class="relative mb-6 w-full">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ $planOfCareSheet->patient_name }}</flux:heading>
                <flux:subheading size="lg">{{ $planOfCareSheet->pt_diagnosis ?: $planOfCareSheet->md_diagnosis }}</flux:subheading>
            </div>
            <div class="flex gap-2">
                <flux:button variant="ghost" wire:click="delete" wire:confirm="{{ __('Delete this plan of care sheet?') }}">
                    {{ __('Delete') }}
                </flux:button>
                <flux:button icon="pencil-square" :href="route('plan-of-care-sheets.edit', $planOfCareSheet)" wire:navigate>
                    {{ __('Edit') }}
                </flux:button>
                <flux:button variant="primary" icon="arrow-down-tray" :href="route('plan-of-care-sheets.pdf', [$planOfCareSheet, 'download' => 1])">
                    {{ __('Download PDF') }}
                </flux:button>
            </div>
        </div>
        <flux:text class="mt-2 text-sm">
            {{ __('Prepared by :name, last updated :date', ['name' => $planOfCareSheet->createdBy?->name ?? '—', 'date' => $planOfCareSheet->updated_at->format('M j, Y g:i A')]) }}
        </flux:text>
        <flux:separator variant="subtle" class="mt-6" />
    </div>

    <iframe
        src="{{ route('plan-of-care-sheets.pdf', $planOfCareSheet) }}"
        title="{{ __('Plan of Care') }}"
        class="h-[80vh] w-full rounded-xl border border-zinc-200 bg-white dark:border-zinc-700"
    ></iframe>
</section>
