<?php

use App\Actions\Visits\SendVisitReminder;
use App\Concerns\HasAthleteProfileFields;
use App\Models\Athlete;
use App\Models\Coach;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The profile form an athlete fills out from their private link, without a
 * login. Anyone holding the link can open it, so what is already on file is
 * never shown, a blank never erases anything, and staff-only fields are not
 * accepted.
 */
new #[Layout('layouts::public')] #[Title('Athlete Profile')] class extends Component {
    use HasAthleteProfileFields, WithFileUploads;

    private const SENDS_PER_HOUR = 20;

    /** Added to what staff already have rather than replacing it, so an allergy on file is never lost. */
    private const ADDED_TO = ['medical_notes', 'current_issues'];

    #[Locked]
    public string $token = '';

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, array{name: string, phone: string, email: string}> */
    public array $coachSlots = [];

    public bool $sent = false;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->athlete();
        $this->clearForm();
    }

    /**
     * Check the link again on every request, so uploads and sending stop the
     * moment it expires or staff turn it off.
     */
    public function hydrate(): void
    {
        $this->athlete();
    }

    private function athlete(): Athlete
    {
        return Athlete::findByProfileLink($this->token) ?? abort(410);
    }

    private function clearForm(): void
    {
        $this->form = array_fill_keys(array_keys($this->athleteProfileRules()), '');
        $this->coachSlots = array_fill(0, 2, ['name' => '', 'phone' => '', 'email' => '']);
        $this->reset('uploads');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            ...collect($this->athleteProfileRules())->mapWithKeys(fn (array $rules, string $field) => ["form.{$field}" => $rules])->all(),
            'coachSlots' => ['array', 'max:2'],
            'coachSlots.*.name' => ['nullable', 'required_with:coachSlots.*.phone,coachSlots.*.email', 'string', 'max:255'],
            'coachSlots.*.phone' => ['nullable', 'string', 'max:255'],
            'coachSlots.*.email' => ['nullable', 'email', 'max:255'],
            ...$this->athleteUploadRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            ...collect($this->athleteProfileRules())->mapWithKeys(fn (array $rules, string $field) => ["form.{$field}" => str_replace('_', ' ', $field)])->all(),
            'coachSlots.*.name' => 'coach name',
            'coachSlots.*.phone' => 'coach phone',
            'coachSlots.*.email' => 'coach email',
            ...$this->athleteUploadAttributes(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'coachSlots.*.name.required_with' => __('Type the coach\'s name too.'),
            'form.height_feet.required_with' => __('Enter the feet too.'),
        ];
    }

    /**
     * The athlete's first name and which fields already have an answer. Never
     * the answers themselves.
     *
     * @return array{first_name: ?string, fields: array<int, string>, coaches: array<int, int>}
     */
    #[Computed]
    public function onFile(): array
    {
        $athlete = $this->athlete();
        $columns = [...array_diff(array_keys($this->athleteProfileRules()), ['height_feet', ...self::ADDED_TO]), ...array_values(Athlete::MEDIA)];
        $fields = array_values(array_filter($columns, fn (string $column) => filled($athlete->{$column})));

        return [
            'first_name' => $athlete->first_name,
            'fields' => in_array('height_inches', $fields, true) ? [...$fields, 'height_feet'] : $fields,
            'coaches' => $athlete->coaches->map(fn (Coach $coach) => (int) $coach->pivot->slot)->all(),
        ];
    }

    public function send(): void
    {
        $validated = $this->validate();
        $answers = array_filter(array_map(fn ($value) => is_string($value) ? trim($value) : $value, $validated['form']), 'filled');
        $coaches = array_filter($validated['coachSlots'], fn (array $line) => filled(trim($line['name'] ?? '')));

        if ($answers === [] && $coaches === [] && array_filter($this->uploads) === []) {
            throw ValidationException::withMessages(['send' => __('Fill in something or add a file first.')]);
        }

        $key = 'athlete-profile-link:'.$this->athlete()->id;

        if (! RateLimiter::attempt($key, self::SENDS_PER_HOUR, fn () => true, 3600)) {
            throw ValidationException::withMessages(['send' => __('This was sent too many times. Please try again in an hour.')]);
        }

        if (isset($answers['height_feet'])) {
            $answers['height_inches'] = $answers['height_feet'] * 12 + (int) ($answers['height_inches'] ?? 0);
        }

        unset($answers['height_feet']);

        $athlete = DB::transaction(function () use ($answers, $coaches): Athlete {
            $athlete = Athlete::query()->lockForUpdate()->findOrFail($this->athlete()->id);
            $textedNumber = SendVisitReminder::toE164($athlete->reminderPhone());

            foreach (array_intersect_key($answers, array_flip(self::ADDED_TO)) as $field => $answer) {
                $answers[$field] = $this->addedTo($field, $athlete->{$field}, $answer);
            }

            $athlete->fill($answers);

            // Whoever agreed to payment texts agreed for the old number, so staff must ask again.
            if (SendVisitReminder::toE164($athlete->reminderPhone()) !== $textedNumber) {
                $athlete->sms_reminders_opt_in = false;
            }

            $athlete->forceFill(['profile_link_submitted_at' => now()])->save();
            $this->saveCoaches($athlete, $coaches);

            activity('athlete')->performedOn($athlete)->log('profile sent from the private link');

            return $athlete;
        }, attempts: 3);

        $this->saveUploads($athlete);
        $this->clearForm();
        unset($this->onFile);
        $this->sent = true;
    }

    /**
     * What staff already have, followed by the athlete's own words and the date.
     */
    private function addedTo(string $field, ?string $existing, string $answer): string
    {
        if (blank($existing) || str_contains($existing, $answer)) {
            return $existing ?: $answer;
        }

        $date = CarbonImmutable::now(config('athletes.timezone'))->format('M j, Y');
        $combined = "{$existing}\n\n".__('Added by the athlete :date:', ['date' => $date])."\n{$answer}";

        // Staff can't save the profile again past this length.
        if (mb_strlen($combined) > 5000) {
            throw ValidationException::withMessages(["form.{$field}" => __('This is too long to add. Please shorten it or tell the clinic.')]);
        }

        return $combined;
    }

    /**
     * Put the typed coaches on their lines, keeping any line left blank. A
     * coach may train others, so contact details already listed never change.
     *
     * @param  array<int, array{name: string, phone: ?string, email: ?string}>  $lines
     */
    private function saveCoaches(Athlete $athlete, array $lines): void
    {
        if ($lines === []) {
            return;
        }

        $slots = $athlete->coaches()->get()->mapWithKeys(fn (Coach $coach) => [(int) $coach->pivot->slot => $coach->id])->all();

        foreach ($lines as $index => $line) {
            $coach = Coach::findOrAdd($line['name']);
            $coach->fill(array_filter(
                ['phone' => trim($line['phone'] ?? ''), 'email' => trim($line['email'] ?? '')],
                fn (string $value, string $field) => $value !== '' && blank($coach->{$field}),
                ARRAY_FILTER_USE_BOTH,
            ))->save();

            $slots = array_diff($slots, [$coach->id]);
            $slots[(int) $index + 1] = $coach->id;
        }

        $athlete->coaches()->sync(collect($slots)->mapWithKeys(fn (int $id, int $slot) => [$id => ['slot' => $slot]])->all());

        // Pivot changes don't reach the audit log on their own.
        activity('athlete')
            ->performedOn($athlete)
            ->withProperties(['coaches' => Coach::whereKey($slots)->pluck('name')->all()])
            ->log('coaches updated');
    }
}; ?>

<div class="space-y-6">
    @if ($sent)
        <div class="space-y-4 text-center">
            <flux:icon.check-circle class="mx-auto size-12 text-green-600 dark:text-green-400" />
            <flux:heading size="xl" level="1">{{ __('Thank you! Your profile was sent.') }}</flux:heading>
            <flux:text>{{ __('You can close this page. To add more later, open the same link again.') }}</flux:text>
            <flux:button wire:click="$set('sent', false)">{{ __('Add something else') }}</flux:button>
        </div>
    @else
        @php($section = 'space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700')
        @php($label = fn (string $field, string $text) => in_array($field, $this->onFile['fields'], true) ? $text.' ('.__('on file').')' : $text)

        <div class="space-y-2">
            <flux:heading size="xl" level="1">{{ __('Hi :name, fill out your athlete profile', ['name' => $this->onFile['first_name']]) }}</flux:heading>
            <flux:text>{{ __('Fill in what you can, then tap Send at the bottom. Nothing is required. If a line says "on file", we already have it: leave it blank to keep it, or type a new answer to change it.') }}</flux:text>
            <flux:text>{{ __('Under 18? Please fill this out with your parent or guardian.') }}</flux:text>
        </div>

        <form wire:submit="send" class="space-y-6">
            <div class="{{ $section }}">
                <flux:heading size="lg">{{ __('About you') }}</flux:heading>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.first_name" :label="$label('first_name', __('First name'))" />
                    <flux:input wire:model="form.last_name" :label="$label('last_name', __('Last name'))" />
                    <flux:select wire:model="form.filled_out_by" :label="$label('filled_out_by', __('Filled out by'))">
                        <flux:select.option value="">{{ __('Who are you?') }}</flux:select.option>
                        @foreach (Athlete::filledOutByOptions() as $option)
                            <flux:select.option value="{{ $option }}">{{ __($option) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="form.phone" type="tel" :label="$label('phone', __('Tel'))" />
                    <flux:input wire:model="form.email" type="email" :label="$label('email', __('Email'))" />
                    <flux:input wire:model="form.address" :label="$label('address', __('Address'))" />
                    <flux:input wire:model="form.date_of_birth" type="date" :label="$label('date_of_birth', __('Birthday'))" />
                    <flux:select wire:model="form.gender" :label="$label('gender', __('Gender'))">
                        <flux:select.option value="">{{ __('Pick gender') }}</flux:select.option>
                        @foreach (Athlete::genders() as $gender)
                            <flux:select.option value="{{ $gender }}">{{ __($gender) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="form.height_feet" type="number" min="1" max="8" :label="$label('height_feet', __('Height (feet)'))" />
                    <flux:input wire:model="form.height_inches" type="number" min="0" max="11" :label="$label('height_inches', __('Height (inches)'))" />
                    <flux:input wire:model="form.weight_lbs" type="number" min="1" step="0.1" :label="$label('weight_lbs', __('Weight (lbs)'))" />
                    <flux:input wire:model="form.nationality" :label="$label('nationality', __('Nationality'))" />
                    <flux:input wire:model="form.occupation" :label="$label('occupation', __('Occupation'))" />
                </div>
            </div>

            <div class="{{ $section }}">
                <flux:heading size="lg">{{ __('Sport') }}</flux:heading>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.sport" :label="$label('sport', __('Sport/s'))" />
                    <flux:input wire:model="form.position" :label="$label('position', __('Position/s'))" />
                    <flux:input wire:model="form.team" :label="$label('team', __('Team name'))" />
                    <flux:input wire:model="form.school" :label="$label('school', __('School / university'))" />
                    <flux:select wire:model="form.athlete_level" :label="$label('athlete_level', __('Athlete level'))">
                        <flux:select.option value="">{{ __('Pick level') }}</flux:select.option>
                        @foreach (Athlete::levels() as $level)
                            <flux:select.option value="{{ $level }}">{{ __($level) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                @foreach ([1, 2] as $number)
                    <flux:separator variant="subtle" />
                    <div class="grid gap-4 sm:grid-cols-3" wire:key="coach-{{ $number }}">
                        <flux:input wire:model="coachSlots.{{ $number - 1 }}.name" :label="__('Coach :number', ['number' => $number]).(in_array($number, $this->onFile['coaches'], true) ? ' ('.__('on file').')' : '')" />
                        <flux:input wire:model="coachSlots.{{ $number - 1 }}.phone" type="tel" :label="__('Coach\'s tel')" />
                        <flux:input wire:model="coachSlots.{{ $number - 1 }}.email" type="email" :label="__('Coach\'s email')" />
                    </div>
                @endforeach
            </div>

            <div class="{{ $section }}">
                <flux:heading size="lg">{{ __('Family and emergency contact') }}</flux:heading>
                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:input wire:model="form.father_name" :label="$label('father_name', __('Father\'s name'))" />
                    <flux:input wire:model="form.father_phone" type="tel" :label="$label('father_phone', __('Father\'s tel'))" />
                    <flux:input wire:model="form.father_email" type="email" :label="$label('father_email', __('Father\'s email'))" />
                    <flux:input wire:model="form.mother_name" :label="$label('mother_name', __('Mother\'s name'))" />
                    <flux:input wire:model="form.mother_phone" type="tel" :label="$label('mother_phone', __('Mother\'s tel'))" />
                    <flux:input wire:model="form.mother_email" type="email" :label="$label('mother_email', __('Mother\'s email'))" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.guardian_name" :label="$label('guardian_name', __('Guardian (if not a parent)'))" />
                    <flux:input wire:model="form.guardian_phone" type="tel" :label="$label('guardian_phone', __('Guardian\'s tel'))" />
                </div>
                <flux:separator variant="subtle" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.emergency_contact_name" :label="$label('emergency_contact_name', __('Emergency contact person'))" />
                    <flux:input wire:model="form.emergency_contact_relationship" :label="$label('emergency_contact_relationship', __('Relationship to you'))" />
                    <flux:input wire:model="form.emergency_contact_phone" type="tel" :label="$label('emergency_contact_phone', __('Emergency contact\'s tel'))" />
                    <flux:input wire:model="form.emergency_contact_email" type="email" :label="$label('emergency_contact_email', __('Emergency contact\'s email'))" />
                </div>
            </div>

            <div class="{{ $section }}">
                <flux:heading size="lg">{{ __('Goals and competition') }}</flux:heading>
                <flux:textarea wire:model="form.short_term_goal" rows="3" :label="$label('short_term_goal', __('Short term goal (1-3 months)'))" />
                <flux:textarea wire:model="form.long_term_goal" rows="3" :label="$label('long_term_goal', __('Long term goal (6-12 months)'))" />
                <flux:textarea wire:model="form.target_performance" rows="2" :label="$label('target_performance', __('Target performance'))" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.target_competition" :label="$label('target_competition', __('Target competition / race'))" />
                    <flux:input wire:model="form.target_competition_date" type="date" :label="$label('target_competition_date', __('Target competition date'))" />
                </div>
            </div>

            <div class="{{ $section }}">
                <flux:heading size="lg">{{ __('Strengths and health') }}</flux:heading>
                <flux:textarea wire:model="form.strengths" rows="3" :label="$label('strengths', __('All strengths'))" />
                <flux:textarea wire:model="form.weaknesses" rows="3" :label="$label('weaknesses', __('All weaknesses'))" />
                <flux:textarea wire:model="form.medical_notes" rows="3" :label="__('All medical, surgery and injury history')" :description="__('Include allergies. This is added to anything we already have.')" />
                <flux:textarea wire:model="form.current_issues" rows="3" :label="__('All existing pain, tightness and issues in the body')" :description="__('This is added to anything we already have.')" />
            </div>

            <div class="{{ $section }}">
                <flux:heading size="lg">{{ __('Pictures and video') }}</flux:heading>
                <flux:text class="text-sm">{{ __('Pictures: JPG, PNG or WebP up to 10 MB. Video: MP4, MOV or WebM up to 100 MB. A long video can take several minutes, so use Wi-Fi and keep this page open. A new file replaces the one on file.') }}</flux:text>
                @foreach ([
                    'id-photo' => __('ID picture (head and chest)'),
                    'full-body-photo' => __('Full body picture'),
                    'action-photo' => __('Action pose picture'),
                    'action-video' => __('Video in action'),
                ] as $slot => $title)
                    @php($column = Athlete::MEDIA[$slot])
                    @php($isVideo = $slot === 'action-video')
                    <div class="space-y-2" wire:key="media-{{ $slot }}" x-data="{ progress: 0 }" x-on:livewire-upload-start="progress = 0" x-on:livewire-upload-progress="progress = $event.detail.progress">
                        <flux:input type="file" wire:model="uploads.{{ $column }}" :label="$label($column, $title)" :accept="$isVideo ? 'video/mp4,video/quicktime,video/webm' : 'image/jpeg,image/png,image/webp'" />
                        <flux:text class="text-sm" wire:loading wire:target="uploads.{{ $column }}">{{ __('Uploading, please wait...') }} <span x-text="progress + '%'"></span></flux:text>
                        @if ($uploads[$column] ?? null)
                            @if (! $isVideo && $uploads[$column]->isPreviewable())
                                <img src="{{ $uploads[$column]->temporaryUrl() }}" alt="{{ $title }}" class="max-h-48 rounded-lg" />
                            @endif
                            <flux:text class="text-sm">{{ __('Ready. Tap Send to keep it.') }}</flux:text>
                        @endif
                    </div>
                @endforeach
            </div>

            <flux:error name="send" />
            @if ($errors->any() && ! $errors->has('send'))
                <flux:text class="text-red-600 dark:text-red-400">{{ __('Not sent yet. Please fix the fields marked in red above.') }}</flux:text>
            @endif

            <flux:button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled" wire:target="uploads, send">{{ __('Send') }}</flux:button>
        </form>
    @endif
</div>
