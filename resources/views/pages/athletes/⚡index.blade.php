<?php

use App\Models\Athlete;
use App\Models\AthleteVisit;
use App\Models\Coach;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Athletes')] class extends Component {
    use WithPagination;

    public string $search = '';

    /** One of the athlete statuses, 'owing', or 'all'. */
    #[Url(as: 'show')]
    public string $filter = Athlete::STATUS_ACTIVE;

    /** A coach's id, or blank for every coach. */
    #[Url(as: 'coach')]
    public string $coachId = '';

    public string $sortBy = 'name';

    public string $sortDirection = 'asc';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'filter', 'coachId'], true)) {
            $this->resetPage();
        }
    }

    public function sort(string $column): void
    {
        $this->sortDirection = $this->sortBy === $column && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $column;
        $this->resetPage();
    }

    #[Computed]
    public function athletes()
    {
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        return Athlete::query()
            ->with('coaches')
            ->addSelect(['first_coach' => Coach::select('name')
                ->join('athlete_coach', 'athlete_coach.coach_id', '=', 'coaches.id')
                ->whereColumn('athlete_coach.athlete_id', 'athletes.id')
                ->orderBy('athlete_coach.slot')
                ->limit(1)])
            ->withBalance()
            ->withCount('visits')
            ->withMax('visits', 'checked_in_at')
            ->withCasts(['visits_max_checked_in_at' => 'datetime'])
            ->when($this->search, fn ($query) => $query->where(function ($query) {
                $query->where('name', 'like', "%{$this->search}%")
                    ->orWhere('athlete_number', ltrim($this->search, '# 0'))
                    ->orWhere('sport', 'like', "%{$this->search}%")
                    ->orWhere('team', 'like', "%{$this->search}%")
                    ->orWhereHas('coaches', fn ($query) => $query->where('coaches.name', 'like', "%{$this->search}%"));
            }))
            ->when(in_array($this->filter, Athlete::statuses(), true), fn ($query) => $query->where('status', $this->filter))
            ->when($this->filter === 'owing', fn ($query) => $query->whereHas('visits', fn ($query) => $query->unpaid()))
            ->when($this->coachId !== '', fn ($query) => $query->whereHas('coaches', fn ($query) => $query->whereKey($this->coachId)))
            ->when($this->sortBy === 'coach', fn ($query) => $query
                ->orderByRaw('first_coach is null')
                ->orderBy('first_coach', $direction))
            ->when($this->sortBy === 'number', fn ($query) => $query->orderBy('athlete_number', $direction))
            ->when(in_array($this->sortBy, ['sport', 'team'], true), fn ($query) => $query
                ->orderByRaw("{$this->sortBy} is null")
                ->orderBy($this->sortBy, $direction))
            ->orderBy('name', $this->sortBy === 'name' ? $direction : 'asc')
            ->paginate(15);
    }

    /**
     * @return Collection<int, Coach>
     */
    #[Computed]
    public function coaches(): Collection
    {
        return Coach::orderBy('name')->get();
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
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search name, #, coach, sport or team')" class="max-w-64" />
        <div class="w-44">
            <flux:select wire:model.live="filter" :aria-label="__('Show')">
                <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
                <flux:select.option value="owing">{{ __('Owes payment') }}</flux:select.option>
                <flux:select.option value="inactive">{{ __('Inactive') }}</flux:select.option>
                <flux:select.option value="all">{{ __('Everyone') }}</flux:select.option>
            </flux:select>
        </div>
        <div class="w-52">
            <flux:select wire:model.live="coachId" :aria-label="__('Coach')">
                <flux:select.option value="">{{ __('All coaches') }}</flux:select.option>
                @foreach ($this->coaches as $coach)
                    <flux:select.option value="{{ $coach->id }}">{{ $coach->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <flux:spacer />

        <flux:button icon="user-group" :href="route('athletes.board')" wire:navigate>{{ __('Training board') }}</flux:button>
        <flux:button variant="primary" icon="plus" :href="route('athletes.create')" wire:navigate>{{ __('Register athlete') }}</flux:button>
    </div>

    <flux:table :paginate="$this->athletes">
        <flux:table.columns>
            <flux:table.column sortable :sorted="$sortBy === 'number'" :direction="$sortDirection" wire:click="sort('number')">{{ __('#') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')">{{ __('Name') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'coach'" :direction="$sortDirection" wire:click="sort('coach')">{{ __('Coach') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'sport'" :direction="$sortDirection" wire:click="sort('sport')">{{ __('Sport') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'team'" :direction="$sortDirection" wire:click="sort('team')">{{ __('Team') }}</flux:table.column>
            <flux:table.column>{{ __('Visits') }}</flux:table.column>
            <flux:table.column>{{ __('Last visit') }}</flux:table.column>
            <flux:table.column>{{ __('Payment') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->athletes as $athlete)
                <flux:table.row :key="$athlete->id">
                    <flux:table.cell>{{ $athlete->athlete_number }}</flux:table.cell>
                    <flux:table.cell variant="strong">
                        <flux:link :href="route('athletes.show', $athlete)" wire:navigate>{{ $athlete->name }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell>{{ $athlete->coaches->pluck('name')->implode(', ') }}</flux:table.cell>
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
                    <flux:table.cell colspan="8">{{ __('No athletes found.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
