<?php

use App\Models\Athlete;
use App\Models\AthleteVisit;
use App\Models\Clinic;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Training Board')] class extends Component {
    public string $search = '';

    /** The clinic this screen is for, remembered between visits; blank shows every clinic. */
    #[Session]
    public string $clinicId = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $this->updatedClinicId();
    }

    public function updatedClinicId(): void
    {
        if ($this->clinicId !== '' && ! Clinic::whereKey($this->clinicId)->exists()) {
            $this->clinicId = '';
        }
    }

    public function add(int $athleteId): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        Athlete::query()
            ->where('status', Athlete::STATUS_ACTIVE)
            ->findOrFail($athleteId)
            ->checkIn(auth()->user(), $this->clinicId === '' ? null : (int) $this->clinicId);

        $this->search = '';
    }

    public function finish(int $visitId): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        AthleteVisit::query()->onBoard()->whereKey($visitId)->first()?->update(['checked_out_at' => now()]);
    }

    public function markPaid(int $visitId): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        AthleteVisit::query()->unpaid()->whereKey($visitId)->first()?->update(['paid_at' => now()]);
    }

    public function remove(int $visitId): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $visit = AthleteVisit::query()->onBoard()->findOrFail($visitId);

        if (! $visit->isRemovable()) {
            Flux::toast(variant: 'danger', text: __('This session has a payment or notes, so it can\'t be removed. Finish it instead.'));

            return;
        }

        $visit->delete();
    }

    /**
     * @return Collection<int, AthleteVisit>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return AthleteVisit::query()
            ->onBoard()
            ->with(['athlete' => fn ($query) => $query->withBalance()->with('coaches'), 'clinic'])
            ->when($this->clinicId !== '', fn ($query) => $query->where('clinic_id', $this->clinicId))
            ->oldest('checked_in_at')
            ->oldest('id')
            ->get();
    }

    /**
     * Active athletes who aren't already on a board.
     *
     * @return Collection<int, Athlete>
     */
    #[Computed]
    public function available(): Collection
    {
        return Athlete::query()
            ->where('status', Athlete::STATUS_ACTIVE)
            ->with('coaches')
            ->whereDoesntHave('visits', fn ($query) => $query->onBoard())
            ->when($this->search, fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
            ->orderBy('name')
            ->limit(30)
            ->get();
    }

    /**
     * @return Collection<int, Clinic>
     */
    #[Computed]
    public function clinics(): Collection
    {
        return Clinic::orderBy('name')->get();
    }
}; ?>

<section class="w-full" wire:poll.15s>
    @php($timezone = config('athletes.timezone'))

    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ __('Training Board') }}</flux:heading>
            <flux:subheading size="lg">
                {{ trans_choice('{0} No one training right now|{1} :count athlete training now|[2,*] :count athletes training now', $this->sessions->count()) }}
            </flux:subheading>
        </div>
        @if ($this->clinics->isNotEmpty())
            <div class="w-56">
                <flux:select wire:model.live="clinicId" :aria-label="__('Clinic')">
                    <flux:select.option value="">{{ __('All clinics') }}</flux:select.option>
                    @foreach ($this->clinics as $clinic)
                        <flux:select.option value="{{ $clinic->id }}">{{ $clinic->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-[16rem_1fr]">
        <div class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading>{{ __('Add an athlete') }}</flux:heading>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search name')" :aria-label="__('Search name')" />
            <div class="max-h-[60vh] space-y-1 overflow-y-auto">
                @forelse ($this->available as $athlete)
                    <button
                        type="button"
                        wire:key="available-{{ $athlete->id }}"
                        wire:click="add({{ $athlete->id }})"
                        wire:loading.attr="disabled"
                        class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-start text-sm hover:bg-zinc-100 dark:hover:bg-zinc-700"
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-medium">{{ $athlete->name }}</span>
                            <span class="block truncate text-xs text-zinc-500">{{ collect([$athlete->sport, $athlete->coachNames()])->filter()->implode(' · ') }}</span>
                        </span>
                        <flux:icon.plus variant="mini" />
                    </button>
                @empty
                    <flux:text class="text-sm">{{ __('No other athletes found.') }}</flux:text>
                @endforelse
            </div>
            <flux:button icon="plus" :href="route('athletes.create')" wire:navigate class="w-full">{{ __('Register new athlete') }}</flux:button>
        </div>

        <div class="grid items-start gap-4 md:grid-cols-2 2xl:grid-cols-3">
            @forelse ($this->sessions as $session)
                @php($owedBefore = (float) $session->athlete->balance - ($session->paid_at ? 0 : (float) $session->amount))
                <div wire:key="session-{{ $session->id }}" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="flex items-start justify-between gap-2">
                        @if ($photo = $session->athlete->mediaUrl('id-photo'))
                            <img src="{{ $photo }}" alt="" class="size-12 shrink-0 rounded-full object-cover" />
                        @endif
                        <div class="min-w-0 flex-1">
                            <flux:heading size="lg">
                                <flux:link :href="route('athletes.show', $session->athlete)" variant="ghost" wire:navigate>{{ $session->athlete->name }}</flux:link>
                            </flux:heading>
                            <flux:text class="text-sm">
                                {{ collect([$session->athlete->sport, $session->athlete->coachNames(), __('in at :time', ['time' => $session->checked_in_at->timezone($timezone)->format('g:i A')]), $session->clinic?->name])->filter()->implode(' · ') }}
                            </flux:text>
                        </div>
                        @if ($session->isFree())
                            <flux:badge size="sm">{{ __('No charge') }}</flux:badge>
                        @elseif ($session->paid_at)
                            <flux:badge size="sm" color="green">{{ __('Paid') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="red">{{ __('Unpaid') }} ${{ $session->amount }}</flux:badge>
                        @endif
                    </div>

                    @if ($owedBefore > 0)
                        <flux:text class="text-sm text-red-600 dark:text-red-400">{{ __('Also owes $:amount from earlier sessions', ['amount' => number_format($owedBefore, 2)]) }}</flux:text>
                    @endif

                    @if ($session->athlete->medical_notes)
                        <flux:text class="text-sm"><strong>{{ __('Medical') }}:</strong> {{ $session->athlete->medical_notes }}</flux:text>
                    @endif

                    <livewire:athlete-visit-notes :visit-id="$session->id" :key="'notes-'.$session->id" />

                    <div class="flex flex-wrap gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-700">
                        @if (! $session->paid_at && ! $session->isFree())
                            <flux:button size="sm" variant="primary" wire:click="markPaid({{ $session->id }})">{{ __('Mark paid') }}</flux:button>
                        @endif
                        <flux:button size="sm" wire:click="finish({{ $session->id }})" wire:confirm="{{ __('Finish this session? Any note you haven\'t added yet will be lost.') }}">{{ __('Finish') }}</flux:button>
                        <flux:spacer />
                        <flux:button size="sm" variant="ghost" wire:click="remove({{ $session->id }})" wire:confirm="{{ __('Remove this check-in? Use this only if it was added by mistake.') }}">{{ __('Remove') }}</flux:button>
                    </div>
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center md:col-span-2 2xl:col-span-3 dark:border-zinc-600">
                    <flux:text>{{ __('Pick a name from the list when an athlete arrives.') }}</flux:text>
                </div>
            @endforelse
        </div>
    </div>
</section>
