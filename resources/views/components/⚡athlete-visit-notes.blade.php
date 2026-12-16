<?php

use App\Models\AthleteNote;
use App\Models\AthleteVisit;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One session's progress notes and the form to add to them. Its own component
 * so the training board can refresh without disturbing a note being typed.
 */
new class extends Component {
    #[Locked]
    public int $visitId;

    public string $activity = '';

    public string $body = '';

    public function mount(int $visitId): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $this->visitId = $visitId;
    }

    public function add(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $validated = $this->validate([
            'activity' => ['nullable', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:2000'],
        ], attributes: ['body' => __('progress note')]);

        AthleteVisit::findOrFail($this->visitId)->notes()->create([
            'created_by' => auth()->id(),
            'activity' => $validated['activity'] ?: null,
            'body' => $validated['body'],
        ]);

        $this->reset('activity', 'body');
        unset($this->notes);
    }

    /**
     * @return Collection<int, AthleteNote>
     */
    #[Computed]
    public function notes(): Collection
    {
        return AthleteNote::query()
            ->with('createdBy')
            ->where('athlete_visit_id', $this->visitId)
            ->oldest()
            ->oldest('id')
            ->get();
    }
}; ?>

<div class="space-y-3">
    @if ($this->notes->isNotEmpty())
        <ul class="space-y-2">
            @foreach ($this->notes as $note)
                <li wire:key="note-{{ $note->id }}" class="rounded-lg bg-zinc-50 px-3 py-2 text-sm dark:bg-zinc-700/50">
                    <div class="whitespace-pre-line break-words">@if ($note->activity)<strong>{{ $note->activity }}:</strong> @endif{{ $note->body }}</div>
                    <flux:text class="mt-1 text-xs">
                        {{ $note->created_at->timezone(config('athletes.timezone'))->format('g:i A') }}@if ($note->createdBy), {{ $note->createdBy->name }}@endif
                    </flux:text>
                </li>
            @endforeach
        </ul>
    @endif

    <form wire:submit="add" class="space-y-2">
        <flux:input wire:model="activity" size="sm" list="activities-{{ $visitId }}" maxlength="100" :placeholder="__('Activity, e.g. Treadmill')" :aria-label="__('Activity')" />
        <datalist id="activities-{{ $visitId }}">
            @foreach (AthleteNote::suggestedActivities() as $suggestion)
                <option value="{{ $suggestion }}"></option>
            @endforeach
        </datalist>
        <flux:textarea wire:model="body" rows="2" :placeholder="__('Progress, e.g. 10 mins at 6 mph, no pain')" :aria-label="__('Progress note')" />
        <flux:error name="activity" />
        <flux:error name="body" />
        <flux:button type="submit" size="sm" icon="plus">{{ __('Add note') }}</flux:button>
    </form>
</div>
