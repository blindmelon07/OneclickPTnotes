<?php

use App\Actions\Athletes\SendAthletePaymentReminder;
use App\Actions\Visits\SendVisitReminder;
use App\Models\Athlete;
use App\Models\AthleteVisit;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Athlete')] class extends Component {
    use WithPagination;

    #[Locked]
    public Athlete $athlete;

    /** Shown once, right after it is made; only its hash is stored. */
    #[Locked]
    public ?string $newProfileLink = null;

    public function mount(Athlete $athlete): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $this->athlete = $athlete;
    }

    public function createProfileLink(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $this->newProfileLink = $this->athlete->createProfileLink();
    }

    public function turnOffProfileLink(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $this->athlete->turnOffProfileLink();
        $this->newProfileLink = null;

        Flux::toast(variant: 'success', text: __('The private link is turned off.'));
    }

    public function togglePaid(int $visitId): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $visit = $this->athlete->visits()->findOrFail($visitId);
        $visit->update(['paid_at' => $visit->paid_at ? null : now()]);
    }

    public function markAllPaid(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        // One at a time, so each payment reaches the audit log.
        $this->athlete->visits()->unpaid()->get()->each(fn (AthleteVisit $visit) => $visit->update(['paid_at' => now()]));

        Flux::toast(variant: 'success', text: __('All sessions marked paid.'));
    }

    public function sendReminder(SendAthletePaymentReminder $sendPaymentReminder): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        if ($this->reminderBlockedBecause !== null) {
            Flux::toast(variant: 'danger', text: $this->reminderBlockedBecause);

            return;
        }

        $sendPaymentReminder($this->athlete)
            ? Flux::toast(variant: 'success', text: __('Payment reminder sent.'))
            : Flux::toast(variant: 'danger', text: __('The reminder could not be sent. The number may have opted out of texts.'));

        unset($this->reminderBlockedBecause);
    }

    /**
     * Why a reminder can't be sent right now, or null when it can.
     */
    #[Computed]
    public function reminderBlockedBecause(): ?string
    {
        return match (true) {
            ! SendVisitReminder::isConfigured() => __('Text messaging is not set up yet.'),
            ! $this->athlete->sms_reminders_opt_in => __('This athlete has not agreed to text reminders.'),
            SendVisitReminder::toE164($this->athlete->reminderPhone()) === null => __('There is no valid phone number to text.'),
            default => null,
        };
    }

    #[Computed]
    public function balance(): float
    {
        return (float) $this->athlete->visits()->unpaid()->sum('amount');
    }

    #[Computed]
    public function visits()
    {
        return $this->athlete->visits()->with('clinic')->latest('checked_in_at')->latest('id')->paginate(10);
    }
}; ?>

<section class="w-full">
    @php($timezone = config('athletes.timezone'))
    @php($contact = fn (?string ...$parts) => collect($parts)->filter()->implode("\n"))

    <div class="relative mb-6 w-full">
        <div class="flex flex-wrap items-center justify-between gap-3">
            @if ($photo = $athlete->mediaUrl('id-photo'))
                <img src="{{ $photo }}" alt="{{ $athlete->name }}" class="size-20 shrink-0 rounded-xl object-cover" />
            @endif
            <div class="flex-1">
                <div class="flex items-center gap-2">
                    <flux:heading size="xl" level="1">{{ $athlete->name }}</flux:heading>
                    @if ($athlete->status === Athlete::STATUS_INACTIVE)
                        <flux:badge size="sm">{{ __('Inactive') }}</flux:badge>
                    @endif
                </div>
                <flux:subheading size="lg">{{ collect([$athlete->sport, $athlete->position, $athlete->team, $athlete->athlete_level])->filter()->implode(' · ') }}</flux:subheading>
            </div>
            <flux:button icon="pencil-square" :href="route('athletes.edit', $athlete)" wire:navigate>{{ __('Edit') }}</flux:button>
        </div>
        <flux:separator variant="subtle" class="mt-6" />
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-[20rem_1fr]">
        <div class="space-y-6">
            <div class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:heading>{{ __('Balance') }}</flux:heading>
                <div @class(['text-3xl font-semibold', 'text-red-600 dark:text-red-400' => $this->balance > 0])>${{ number_format($this->balance, 2) }}</div>
                <flux:text class="text-sm">{{ __('$:rate per session', ['rate' => $athlete->session_rate]) }}</flux:text>
                @if ($this->balance > 0)
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" variant="primary" wire:click="markAllPaid" wire:confirm="{{ __('Mark every unpaid session as paid?') }}">{{ __('Mark all paid') }}</flux:button>
                        <flux:button size="sm" icon="chat-bubble-left" wire:click="sendReminder" wire:confirm="{{ __('Text a payment reminder now?') }}" :disabled="$this->reminderBlockedBecause !== null">{{ __('Send reminder') }}</flux:button>
                    </div>
                    @if ($this->reminderBlockedBecause)
                        <flux:text class="text-sm">{{ $this->reminderBlockedBecause }}</flux:text>
                    @endif
                @endif
                @if ($athlete->payment_reminder_sent_at)
                    <flux:text class="text-sm">{{ __('Last reminder: :date', ['date' => $athlete->payment_reminder_sent_at->timezone($timezone)->format('M j, Y g:i A')]) }}</flux:text>
                @endif
            </div>

            <div class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:heading>{{ __('Private link for the athlete') }}</flux:heading>
                @if ($newProfileLink)
                    <flux:input :value="$newProfileLink" :label="__('Copy this link and send it to the athlete')" readonly copyable wire:key="{{ $newProfileLink }}" />
                    <flux:text class="text-sm">{{ __('Copy it now. It will not be shown again. Anyone who has this link can fill out the form, so send it only to the athlete or their parent.') }}</flux:text>
                @elseif (! $athlete->hasWorkingProfileLink())
                    <flux:text class="text-sm">{{ __('The athlete can fill out their profile and upload their pictures and video from their phone, without a login.') }}</flux:text>
                @endif
                @if ($athlete->hasWorkingProfileLink())
                    <flux:text class="text-sm">{{ __('Works until :date.', ['date' => $athlete->profile_link_expires_at->timezone($timezone)->format('M j, Y g:i A')]) }}</flux:text>
                @endif
                <div class="flex flex-wrap gap-2">
                    @if ($athlete->hasWorkingProfileLink())
                        <flux:button size="sm" icon="link" wire:click="createProfileLink" wire:confirm="{{ __('Make a new link? The old link will stop working.') }}">{{ __('Make a new link') }}</flux:button>
                        <flux:button size="sm" variant="ghost" wire:click="turnOffProfileLink" wire:confirm="{{ __('Turn off this link? The athlete will not be able to use it anymore.') }}">{{ __('Turn off') }}</flux:button>
                    @else
                        <flux:button size="sm" icon="link" wire:click="createProfileLink">{{ __('Create link') }}</flux:button>
                    @endif
                </div>
                @if ($athlete->profile_link_submitted_at)
                    <flux:text class="text-sm">{{ __('Last sent by the athlete: :date', ['date' => $athlete->profile_link_submitted_at->timezone($timezone)->format('M j, Y g:i A')]) }}</flux:text>
                @endif
            </div>

            <dl class="space-y-3 rounded-xl border border-zinc-200 p-4 text-sm dark:border-zinc-700">
                @foreach ([
                    'Athlete #' => $athlete->athlete_number,
                    'Date enrolled' => $athlete->date_enrolled?->format('M j, Y'),
                    'Filled out by' => $athlete->filled_out_by,
                    'Birthday' => $athlete->date_of_birth ? $athlete->date_of_birth->format('M j, Y').' ('.__('age :age', ['age' => $athlete->date_of_birth->age]).')' : null,
                    'Gender' => $athlete->gender,
                    'Height' => $athlete->height_inches ? intdiv($athlete->height_inches, 12).' ft '.($athlete->height_inches % 12).' in' : null,
                    'Weight' => $athlete->weight_lbs ? (float) $athlete->weight_lbs.' lbs' : null,
                    'Nationality' => $athlete->nationality,
                    'Occupation' => $athlete->occupation,
                    'Phone' => $athlete->phone,
                    'Email' => $athlete->email,
                    'Address' => $athlete->address,
                    'School / university' => $athlete->school,
                    ...$athlete->coaches->values()->mapWithKeys(fn ($coach, $index) => ['Coach '.($index + 1) => $contact($coach->name, $coach->phone, $coach->email)]),
                    'Father' => $contact($athlete->father_name, $athlete->father_phone, $athlete->father_email),
                    'Mother' => $contact($athlete->mother_name, $athlete->mother_phone, $athlete->mother_email),
                    'Guardian' => $contact($athlete->guardian_name, $athlete->guardian_phone),
                    'Emergency contact' => $contact($athlete->emergency_contact_name, $athlete->emergency_contact_relationship, $athlete->emergency_contact_phone, $athlete->emergency_contact_email),
                ] as $label => $value)
                    @if (filled($value))
                        <div>
                            <dt class="text-zinc-500">{{ __($label) }}</dt>
                            <dd class="whitespace-pre-line break-words">{{ $value }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        </div>

        <div class="space-y-4">
            @php($goals = array_filter([
                'Short term goal (1-3 months)' => $athlete->short_term_goal,
                'Long term goal (6-12 months)' => $athlete->long_term_goal,
                'Target performance' => $athlete->target_performance,
                'Training goals' => $athlete->goals,
                'Strengths' => $athlete->strengths,
                'Weaknesses' => $athlete->weaknesses,
                'Medical, surgery and injury history' => $athlete->medical_notes,
                'Existing pain, tightness and issues' => $athlete->current_issues,
            ], 'filled'))
            @if ($athlete->target_competition || $athlete->target_competition_date)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div>
                        <flux:text class="text-sm">{{ __('Target competition / race') }}</flux:text>
                        <div class="font-medium">{{ collect([$athlete->target_competition, $athlete->target_competition_date?->format('M j, Y')])->filter()->implode(' · ') }}</div>
                    </div>
                    @if ($countdown = Athlete::countdownTo($athlete->target_competition_date?->toDateString()))
                        <flux:badge color="red">{{ $countdown }}</flux:badge>
                    @endif
                </div>
            @endif

            @if ($goals)
                <dl class="grid gap-4 rounded-xl border border-zinc-200 p-4 text-sm sm:grid-cols-2 dark:border-zinc-700">
                    @foreach ($goals as $label => $value)
                        <div>
                            <dt class="text-zinc-500">{{ __($label) }}</dt>
                            <dd class="whitespace-pre-line break-words">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            @if ($athlete->bmi() || $athlete->baseline_assessment)
                <div class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:heading>{{ __('Baseline physical assessment') }}</flux:heading>
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        @if ($athlete->bmi())
                            <div>
                                <dt class="text-zinc-500">{{ __('BMI') }}</dt>
                                <dd>{{ $athlete->bmi() }}</dd>
                            </div>
                        @endif
                        @foreach (Athlete::baselineMeasures() as $key => $measure)
                            @if (filled($athlete->baseline_assessment[$key] ?? null))
                                <div>
                                    <dt class="text-zinc-500">{{ __($measure['label']) }} ({{ __($measure['measure']) }})</dt>
                                    <dd class="break-words">{{ $athlete->baseline_assessment[$key] }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                </div>
            @endif

            @if ($athlete->full_body_photo_path || $athlete->action_photo_path || $athlete->action_video_path)
                <div class="flex flex-wrap gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    @foreach (['full-body-photo' => __('Full body'), 'action-photo' => __('Action pose')] as $slot => $label)
                        @if ($url = $athlete->mediaUrl($slot))
                            <a href="{{ $url }}" target="_blank"><img src="{{ $url }}" alt="{{ $label }}" class="max-h-48 rounded-lg" /></a>
                        @endif
                    @endforeach
                    @if ($url = $athlete->mediaUrl('action-video'))
                        <video src="{{ $url }}" controls preload="metadata" class="max-h-48 rounded-lg"></video>
                    @endif
                </div>
            @endif

            <flux:heading size="lg">{{ __('Visits (:count)', ['count' => $this->visits->total()]) }}</flux:heading>
            @forelse ($this->visits as $visit)
                @php($start = $visit->checked_in_at->timezone($timezone))
                <div wire:key="visit-{{ $visit->id }}" class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-medium">{{ $start->format('D, M j, Y') }}</div>
                            <flux:text class="text-sm">{{ $start->format('g:i A') }}{{ $visit->checked_out_at ? ' - '.$visit->checked_out_at->timezone($timezone)->format('g:i A') : '' }}{{ $visit->clinic ? ' · '.$visit->clinic->name : '' }}</flux:text>
                        </div>
                        @if ($visit->isFree())
                            <flux:badge size="sm">{{ __('No charge') }}</flux:badge>
                        @else
                            <div class="flex items-center gap-2">
                                <flux:badge size="sm" :color="$visit->paid_at ? 'green' : 'red'">
                                    ${{ $visit->amount }} {{ $visit->paid_at ? __('paid :date', ['date' => $visit->paid_at->timezone($timezone)->format('M j')]) : __('unpaid') }}
                                </flux:badge>
                                @if ($visit->paid_at)
                                    <flux:button size="xs" variant="ghost" wire:click="togglePaid({{ $visit->id }})" wire:confirm="{{ __('Change this session back to unpaid?') }}">{{ __('Undo') }}</flux:button>
                                @else
                                    <flux:button size="xs" wire:click="togglePaid({{ $visit->id }})">{{ __('Mark paid') }}</flux:button>
                                @endif
                            </div>
                        @endif
                    </div>
                    <livewire:athlete-visit-notes :visit-id="$visit->id" :key="'notes-'.$visit->id" />
                </div>
            @empty
                <flux:text>{{ __('No visits yet. Add this athlete on the training board when they arrive.') }}</flux:text>
            @endforelse
            <flux:pagination :paginator="$this->visits" />
        </div>
    </div>
</section>
