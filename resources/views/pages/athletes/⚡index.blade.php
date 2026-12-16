<?php

use App\Models\Athlete;
use App\Models\AthleteVisit;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Athletes')] class extends Component {
    use WithPagination;

    public string $search = '';

    /** One of the athlete statuses, 'owing', or blank for everyone. */
    public string $filter = Athlete::STATUS_ACTIVE;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'filter'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function athletes()
    {
        return Athlete::query()
            ->withBalance()
            ->withCount('visits')
            ->withMax('visits', 'checked_in_at')
            ->withCasts(['visits_max_checked_in_at' => 'datetime'])
            ->when($this->search, fn ($query) => $query->where(function ($query) {
                $query->where('name', 'like', "%{$this->search}%")
                    ->orWhere('sport', 'like', "%{$this->search}%")
                    ->orWhere('team', 'like', "%{$this->search}%");
            }))
            ->when(in_array($this->filter, Athlete::statuses(), true), fn ($query) => $query->where('status', $this->filter))
            ->when($this->filter === 'owing', fn ($query) => $query->whereHas('visits', fn ($query) => $query->unpaid()))
            ->orderBy('name')
            ->paginate(15);
    }

    #[Computed]
    public function totalOwed(): float
    {
        return (float) AthleteVisit::query()->unpaid()->sum('amount');
    }
}; ?>

<section class="w-full">
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ __('Athletes') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('$:amount unpaid across all athletes', ['amount' => number_format($this->totalOwed, 2)]) }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search name, sport or team')" class="max-w-64" />
        <div class="w-44">
            <flux:select wire:model.live="filter" :aria-label="__('Show')">
                <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
                <flux:select.option value="owing">{{ __('Owes payment') }}</flux:select.option>
                <flux:select.option value="inactive">{{ __('Inactive') }}</flux:select.option>
                <flux:select.option value="">{{ __('Everyone') }}</flux:select.option>
            </flux:select>
        </div>

        <flux:spacer />

        <flux:button icon="user-group" :href="route('athletes.board')" wire:navigate>{{ __('Training board') }}</flux:button>
        <flux:button variant="primary" icon="plus" :href="route('athletes.create')" wire:navigate>{{ __('Register athlete') }}</flux:button>
    </div>

    <flux:table :paginate="$this->athletes">
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Sport') }}</flux:table.column>
            <flux:table.column>{{ __('Team / school') }}</flux:table.column>
            <flux:table.column>{{ __('Visits') }}</flux:table.column>
            <flux:table.column>{{ __('Last visit') }}</flux:table.column>
            <flux:table.column>{{ __('Payment') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->athletes as $athlete)
                <flux:table.row :key="$athlete->id">
                    <flux:table.cell variant="strong">
                        <flux:link :href="route('athletes.show', $athlete)" wire:navigate>{{ $athlete->name }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell>{{ $athlete->sport }}</flux:table.cell>
                    <flux:table.cell>{{ $athlete->team }}</flux:table.cell>
                    <flux:table.cell>{{ $athlete->visits_count }}</flux:table.cell>
                    <flux:table.cell>{{ $athlete->visits_max_checked_in_at?->timezone(config('athletes.timezone'))->format('M j, Y') }}</flux:table.cell>
                    <flux:table.cell>
                        @if ((float) $athlete->balance > 0)
                            <flux:badge size="sm" color="red">{{ __('Owes') }} ${{ number_format((float) $athlete->balance, 2) }}</flux:badge>
                        @elseif ($athlete->visits_count > 0)
                            <flux:badge size="sm" color="green">{{ __('Paid up') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">{{ __('No athletes found.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
