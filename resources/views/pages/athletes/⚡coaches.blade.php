<?php

use App\Models\Coach;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Coaches')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $sortBy = 'name';

    public string $sortDirection = 'asc';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function sort(string $column): void
    {
        $this->sortDirection = $this->sortBy === $column && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $column;
        $this->resetPage();
    }

    #[Computed]
    public function coaches()
    {
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        return Coach::query()
            ->withCount('athletes')
            ->when($this->search, fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
            ->when($this->sortBy === 'athletes', fn ($query) => $query->orderBy('athletes_count', $direction))
            ->orderBy('name', $this->sortBy === 'name' ? $direction : 'asc')
            ->paginate(25);
    }
}; ?>

<section class="w-full">
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ __('Coaches') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Coaches are added when you register an athlete. Click a name to see their athletes.') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search coach name')" :aria-label="__('Search coach name')" class="max-w-64" />
        <flux:spacer />
        <flux:button variant="primary" icon="plus" :href="route('athletes.create')" wire:navigate>{{ __('Register athlete') }}</flux:button>
    </div>

    <flux:table :paginate="$this->coaches">
        <flux:table.columns>
            <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')">{{ __('Coach') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'athletes'" :direction="$sortDirection" wire:click="sort('athletes')">{{ __('Athletes') }}</flux:table.column>
            <flux:table.column>{{ __('Tel') }}</flux:table.column>
            <flux:table.column>{{ __('Email') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->coaches as $coach)
                <flux:table.row :key="$coach->id">
                    <flux:table.cell variant="strong">
                        <flux:link :href="route('athletes.index', ['coach' => $coach->id, 'show' => 'all'])" wire:navigate>{{ $coach->name }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell>{{ $coach->athletes_count }}</flux:table.cell>
                    <flux:table.cell>{{ $coach->phone }}</flux:table.cell>
                    <flux:table.cell>{{ $coach->email }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4">{{ __('No coaches found.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
