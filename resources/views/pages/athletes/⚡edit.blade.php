<?php

use App\Models\Athlete;
use App\Models\Coach;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Athlete Profile')] class extends Component {
    use WithFileUploads;

    private const NEW_COACH = 'new';

    private const DATES = ['date_of_birth', 'date_enrolled', 'target_competition_date'];

    #[Locked]
    public ?Athlete $athlete = null;

    /** @var array<string, mixed> */
    public array $form = [
        'filled_out_by' => '',
        'first_name' => '',
        'last_name' => '',
        'phone' => '',
        'email' => '',
        'address' => '',
        'athlete_number' => '',
        'date_enrolled' => '',
        'date_of_birth' => '',
        'gender' => '',
        'height_feet' => '',
        'height_inches' => '',
        'weight_lbs' => '',
        'nationality' => '',
        'occupation' => '',
        'sport' => '',
        'team' => '',
        'position' => '',
        'school' => '',
        'athlete_level' => '',
        'father_name' => '',
        'father_phone' => '',
        'father_email' => '',
        'mother_name' => '',
        'mother_phone' => '',
        'mother_email' => '',
        'guardian_name' => '',
        'guardian_phone' => '',
        'emergency_contact_name' => '',
        'emergency_contact_relationship' => '',
        'emergency_contact_phone' => '',
        'emergency_contact_email' => '',
        'goals' => '',
        'short_term_goal' => '',
        'long_term_goal' => '',
        'target_performance' => '',
        'target_competition' => '',
        'target_competition_date' => '',
        'strengths' => '',
        'weaknesses' => '',
        'medical_notes' => '',
        'current_issues' => '',
        'baseline_assessment' => [],
        'session_rate' => '',
        'status' => Athlete::STATUS_ACTIVE,
        'sms_reminders_opt_in' => false,
    ];

    /**
     * The form's two coach lines. `id` is a listed coach, 'new', or blank.
     *
     * @var array<int, array{id: string, name: string, phone: string, email: string}>
     */
    public array $coachSlots = [
        ['id' => '', 'name' => '', 'phone' => '', 'email' => ''],
        ['id' => '', 'name' => '', 'phone' => '', 'email' => ''],
    ];

    /** @var array<string, mixed> Newly chosen files, keyed by the athlete column that stores their path. */
    public array $uploads = [
        'id_photo_path' => null,
        'full_body_photo_path' => null,
        'action_photo_path' => null,
        'action_video_path' => null,
    ];

    public function mount(?Athlete $athlete = null): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $this->athlete = $athlete?->exists ? $athlete : null;
        $this->form['baseline_assessment'] = array_fill_keys(array_keys(Athlete::baselineMeasures()), '');

        if (! $this->athlete) {
            $this->form['date_enrolled'] = CarbonImmutable::now(config('athletes.timezone'))->toDateString();

            return;
        }

        $height = $this->athlete->height_inches;

        $this->form = [
            ...$this->form,
            ...array_map(fn ($value) => $value ?? '', $this->athlete->only(array_diff(array_keys($this->form), ['height_feet']))),
            ...collect(self::DATES)->mapWithKeys(fn (string $field) => [$field => $this->athlete->{$field}?->toDateString() ?? ''])->all(),
            'height_feet' => $height ? intdiv($height, 12) : '',
            'height_inches' => $height ? $height % 12 : '',
            'baseline_assessment' => [...$this->form['baseline_assessment'], ...($this->athlete->baseline_assessment ?? [])],
        ];

        foreach ($this->athlete->coaches->take(2)->values() as $index => $coach) {
            $this->coachSlots[$index] = $this->coachSlot($coach);
        }
    }

    /**
     * @return array{id: string, name: string, phone: string, email: string}
     */
    private function coachSlot(?Coach $coach, string $id = ''): array
    {
        return [
            'id' => $coach ? (string) $coach->id : $id,
            'name' => '',
            'phone' => $coach?->phone ?? '',
            'email' => $coach?->email ?? '',
        ];
    }

    /**
     * Picking a coach fills in the phone and email already on file.
     */
    public function updatedCoachSlots(mixed $value, string $key): void
    {
        [$index, $field] = [...explode('.', $key), null];

        if ($field === 'id' && in_array($index, ['0', '1'], true)) {
            $this->coachSlots[(int) $index] = $this->coachSlot(Coach::find($value), $value === self::NEW_COACH ? self::NEW_COACH : '');
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $longText = ['nullable', 'string', 'max:5000'];
        $email = ['nullable', 'email', 'max:255'];
        $photo = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'];

        return [
            'form.filled_out_by' => ['nullable', Rule::in(Athlete::filledOutByOptions())],
            'form.first_name' => ['required', 'string', 'max:120'],
            'form.last_name' => ['required', 'string', 'max:120'],
            'form.phone' => $text,
            'form.email' => $email,
            'form.address' => $text,
            'form.athlete_number' => $text,
            'form.date_enrolled' => ['nullable', 'date'],
            'form.date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'form.gender' => ['nullable', Rule::in(Athlete::genders())],
            'form.height_feet' => ['nullable', 'required_with:form.height_inches', 'integer', 'between:1,8'],
            'form.height_inches' => ['nullable', 'integer', 'between:0,11'],
            'form.weight_lbs' => ['nullable', 'numeric', 'decimal:0,1', 'between:1,999'],
            'form.nationality' => $text,
            'form.occupation' => $text,
            'form.sport' => $text,
            'form.team' => $text,
            'form.position' => $text,
            'form.school' => $text,
            'form.athlete_level' => ['nullable', Rule::in(Athlete::levels())],
            'form.father_name' => $text,
            'form.father_phone' => $text,
            'form.father_email' => $email,
            'form.mother_name' => $text,
            'form.mother_phone' => $text,
            'form.mother_email' => $email,
            'form.guardian_name' => $text,
            'form.guardian_phone' => $text,
            'form.emergency_contact_name' => $text,
            'form.emergency_contact_relationship' => $text,
            'form.emergency_contact_phone' => $text,
            'form.emergency_contact_email' => $email,
            'form.goals' => $longText,
            'form.short_term_goal' => $longText,
            'form.long_term_goal' => $longText,
            'form.target_performance' => $longText,
            'form.target_competition' => $text,
            'form.target_competition_date' => ['nullable', 'date'],
            'form.strengths' => $longText,
            'form.weaknesses' => $longText,
            'form.medical_notes' => $longText,
            'form.current_issues' => $longText,
            ...collect(Athlete::baselineMeasures())->mapWithKeys(fn (array $measure, string $key) => ["form.baseline_assessment.{$key}" => $text])->all(),
            'form.session_rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999'],
            'form.status' => ['required', Rule::in(Athlete::statuses())],
            'form.sms_reminders_opt_in' => ['boolean'],
            'coachSlots.*.id' => ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== self::NEW_COACH && ! Coach::whereKey($value)->exists()) {
                    $fail(__('Pick a coach from the list.'));
                }
            }],
            'coachSlots.*.name' => ['nullable', 'required_if:coachSlots.*.id,'.self::NEW_COACH, 'string', 'max:255'],
            'coachSlots.*.phone' => $text,
            'coachSlots.*.email' => $email,
            'uploads.id_photo_path' => $photo,
            'uploads.full_body_photo_path' => $photo,
            'uploads.action_photo_path' => $photo,
            'uploads.action_video_path' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm,video/x-m4v', 'max:102400'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            ...collect($this->form)->mapWithKeys(fn ($value, string $field) => ["form.{$field}" => str_replace('_', ' ', $field)])->all(),
            ...collect(Athlete::baselineMeasures())->mapWithKeys(fn (array $measure, string $key) => ["form.baseline_assessment.{$key}" => $measure['label']])->all(),
            'coachSlots.*.name' => 'coach name',
            'coachSlots.*.phone' => 'coach phone',
            'coachSlots.*.email' => 'coach email',
            'uploads.id_photo_path' => 'ID photo',
            'uploads.full_body_photo_path' => 'full body photo',
            'uploads.action_photo_path' => 'action photo',
            'uploads.action_video_path' => 'video',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'coachSlots.*.name.required_if' => __('Type the new coach\'s name.'),
            'form.height_feet.required_with' => __('Enter the feet too.'),
        ];
    }

    /**
     * @return Collection<int, Coach>
     */
    #[Computed]
    public function coachOptions(): Collection
    {
        return Coach::orderBy('name')->get();
    }

    #[Computed]
    public function age(): ?int
    {
        $birthday = $this->form['date_of_birth'];

        return $birthday && strtotime($birthday) ? max(0, CarbonImmutable::parse($birthday)->age) : null;
    }

    #[Computed]
    public function bmi(): ?float
    {
        return $this->form['height_feet'] === '' ? null : Athlete::calculateBmi(
            (float) $this->form['height_feet'] * 12 + (float) $this->form['height_inches'],
            (float) $this->form['weight_lbs'],
        );
    }

    #[Computed]
    public function countdown(): ?string
    {
        $date = $this->form['target_competition_date'];

        return $date && strtotime($date) ? Athlete::countdownTo($date) : null;
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $attributes = array_map(fn ($value) => $value === '' ? null : $value, $this->validate()['form']);
        $attributes['height_inches'] = $attributes['height_feet'] === null ? null : $attributes['height_feet'] * 12 + (int) $attributes['height_inches'];
        $attributes['baseline_assessment'] = array_filter($attributes['baseline_assessment'], fn ($value) => filled($value)) ?: null;
        unset($attributes['height_feet']);

        $athlete = DB::transaction(function () use ($attributes): Athlete {
            $athlete = $this->athlete ?? new Athlete(['created_by' => auth()->id()]);
            $athlete->fill($attributes)->save();
            $this->saveCoaches($athlete);

            return $athlete;
        });

        $this->saveUploads($athlete);

        Flux::toast(variant: 'success', text: __('Athlete saved.'));

        $this->redirect(route('athletes.show', $athlete), navigate: true);
    }

    /**
     * Save the coach lines. A listed coach's phone and email are corrected for
     * every athlete they train; retyping a listed name never blanks them.
     */
    private function saveCoaches(Athlete $athlete): void
    {
        $slots = [];

        foreach ($this->coachSlots as $index => $line) {
            if ($line['id'] === '' || $line['id'] === null) {
                continue;
            }

            $contact = array_map(fn (string $value) => trim($value) ?: null, ['phone' => $line['phone'], 'email' => $line['email']]);
            $isNew = $line['id'] === self::NEW_COACH;
            $coach = $isNew ? Coach::findOrAdd($line['name']) : Coach::findOrFail($line['id']);
            $coach->update($isNew ? array_filter($contact) : $contact);

            $slots[$coach->id] ??= ['slot' => $index + 1];
        }

        $changes = $athlete->coaches()->sync($slots);

        if (array_filter($changes) !== []) {
            // Pivot changes don't reach the audit log on their own.
            activity('athlete')
                ->performedOn($athlete)
                ->withProperties(['coaches' => Coach::whereKey(array_keys($slots))->pluck('name')->all()])
                ->log('coaches updated');
        }
    }

    private function saveUploads(Athlete $athlete): void
    {
        $replaced = [];

        foreach (Athlete::MEDIA as $column) {
            if ($this->uploads[$column] ?? null) {
                $replaced[] = $athlete->{$column};
                $athlete->{$column} = $this->uploads[$column]->store("athletes/{$athlete->id}", 'local');
            }
        }

        $athlete->save();

        Storage::disk('local')->delete(array_filter($replaced));
    }

    public function removeMedia(string $slot): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);
        abort_unless($this->athlete && isset(Athlete::MEDIA[$slot]), 404);

        $column = Athlete::MEDIA[$slot];
        $path = $this->athlete->{$column};

        $this->athlete->update([$column => null]);

        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }
}; ?>

<section class="w-full">
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ $athlete ? __('Edit athlete profile') : __('New athlete profile') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Only the first name, last name and session rate are required. The rest can be added later.') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    @php($section = 'space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700')

    <form wire:submit="save" class="max-w-4xl space-y-6">
        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Athlete') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.first_name" :label="__('First name')" required />
                <flux:input wire:model="form.last_name" :label="__('Last name')" required />
                <flux:select wire:model="form.filled_out_by" :label="__('Filled out by')">
                    <flux:select.option value="">{{ __('Who are you?') }}</flux:select.option>
                    @foreach (Athlete::filledOutByOptions() as $option)
                        <flux:select.option value="{{ $option }}">{{ __($option) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.phone" type="tel" :label="__('Tel')" />
                <flux:input wire:model="form.email" type="email" :label="__('Email')" class="sm:col-span-2" />
                <flux:input wire:model="form.address" :label="__('Address')" class="sm:col-span-3" />
                <flux:input wire:model="form.athlete_number" :label="__('Athlete #')" />
                <flux:input wire:model="form.date_enrolled" type="date" :label="__('Date enrolled')" />
            </div>
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Personal details') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model.live.blur="form.date_of_birth" type="date" :label="$this->age === null ? __('Birthday') : __('Birthday (age :age)', ['age' => $this->age])" />
                <flux:select wire:model="form.gender" :label="__('Gender')">
                    <flux:select.option value="">{{ __('Pick gender') }}</flux:select.option>
                    @foreach (Athlete::genders() as $gender)
                        <flux:select.option value="{{ $gender }}">{{ __($gender) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model.live.blur="form.weight_lbs" type="number" min="1" step="0.1" :label="__('Weight (lbs)')" />
                <flux:input wire:model.live.blur="form.height_feet" type="number" min="1" max="8" :label="__('Height (feet)')" />
                <flux:input wire:model.live.blur="form.height_inches" type="number" min="0" max="11" :label="__('Height (inches)')" />
                <flux:input wire:model="form.nationality" :label="__('Nationality')" />
                <flux:input wire:model="form.occupation" :label="__('Occupation')" />
            </div>
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Sport') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.sport" :label="__('Sport/s')" />
                <flux:input wire:model="form.position" :label="__('Position/s')" />
                <flux:input wire:model="form.team" :label="__('Team name')" />
                <flux:input wire:model="form.school" :label="__('School / university')" />
                <flux:select wire:model="form.athlete_level" :label="__('Athlete level')">
                    <flux:select.option value="">{{ __('Pick level') }}</flux:select.option>
                    @foreach (Athlete::levels() as $level)
                        <flux:select.option value="{{ $level }}">{{ __($level) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Coaches') }}</flux:heading>
            @foreach ($coachSlots as $index => $line)
                <div class="grid gap-4 sm:grid-cols-3" wire:key="coach-slot-{{ $index }}">
                    <flux:select wire:model.live="coachSlots.{{ $index }}.id" :label="__('Coach :number', ['number' => $index + 1])">
                        <flux:select.option value="">{{ __('Select coach') }}</flux:select.option>
                        <flux:select.option value="new">{{ __('+ Add a new coach') }}</flux:select.option>
                        @foreach ($this->coachOptions as $coach)
                            <flux:select.option value="{{ $coach->id }}">{{ $coach->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @if ($line['id'] !== '')
                        @if ($line['id'] === 'new')
                            <flux:input wire:model="coachSlots.{{ $index }}.name" :label="__('New coach\'s name')" class="sm:col-span-2" />
                        @endif
                        <flux:input wire:model="coachSlots.{{ $index }}.phone" type="tel" :label="__('Tel')" />
                        <flux:input wire:model="coachSlots.{{ $index }}.email" type="email" :label="__('Email')" />
                    @endif
                </div>
            @endforeach
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Family and emergency contact') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach (['father' => __('Father\'s name'), 'mother' => __('Mother\'s name')] as $parent => $label)
                    <flux:input wire:model="form.{{ $parent }}_name" :label="$label" />
                    <flux:input wire:model="form.{{ $parent }}_phone" type="tel" :label="__('Tel')" />
                    <flux:input wire:model="form.{{ $parent }}_email" type="email" :label="__('Email')" />
                @endforeach
                <flux:input wire:model="form.guardian_name" :label="__('Guardian (if not a parent)')" />
                <flux:input wire:model="form.guardian_phone" type="tel" :label="__('Tel')" />
            </div>
            <flux:separator variant="subtle" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.emergency_contact_name" :label="__('Emergency contact person')" />
                <flux:input wire:model="form.emergency_contact_relationship" :label="__('Relationship to athlete')" />
                <flux:input wire:model="form.emergency_contact_phone" type="tel" :label="__('Tel')" />
                <flux:input wire:model="form.emergency_contact_email" type="email" :label="__('Email')" />
            </div>
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Goals and competition') }}</flux:heading>
            @if ($athlete?->goals)
                <flux:textarea wire:model="form.goals" rows="2" :label="__('Training goals (from before)')" />
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:textarea wire:model="form.short_term_goal" rows="3" :label="__('Short term goal (1-3 months)')" />
                <flux:textarea wire:model="form.long_term_goal" rows="3" :label="__('Long term goal (6-12 months)')" />
            </div>
            <flux:textarea wire:model="form.target_performance" rows="2" :label="__('Target performance')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.target_competition" :label="__('Target competition / race')" />
                <flux:input wire:model.live.blur="form.target_competition_date" type="date" :label="__('Target competition date')" />
            </div>
            @if ($this->countdown)
                <flux:text>{{ __('Countdown to competition / race') }}: <strong class="text-red-600 dark:text-red-400">{{ $this->countdown }}</strong></flux:text>
            @endif
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Strengths and health') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:textarea wire:model="form.strengths" rows="3" :label="__('All strengths')" />
                <flux:textarea wire:model="form.weaknesses" rows="3" :label="__('All weaknesses')" />
            </div>
            <flux:textarea wire:model="form.medical_notes" rows="3" :label="__('All medical, surgery and injury history')" :description="__('Include allergies. Shown on the training board while they train.')" />
            <flux:textarea wire:model="form.current_issues" rows="3" :label="__('All existing pain, tightness and issues in the body')" />
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Baseline physical assessment') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <flux:text class="text-sm font-medium">{{ __('BMI') }}</flux:text>
                    <div class="mt-2 text-xl font-semibold">{{ $this->bmi ?? '—' }}</div>
                    <flux:text class="text-sm">{{ __('Worked out from height and weight.') }}</flux:text>
                </div>
                @foreach (Athlete::baselineMeasures() as $key => $measure)
                    <flux:input wire:key="baseline-{{ $key }}" wire:model="form.baseline_assessment.{{ $key }}" :label="__($measure['label']).' ('.__($measure['measure']).')'" />
                @endforeach
            </div>
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Pictures and video') }}</flux:heading>
            <flux:text class="text-sm">{{ __('Pictures: JPG, PNG or WebP up to 10 MB. Video: MP4, MOV or WebM up to 100 MB.') }}</flux:text>
            <div class="grid gap-6 sm:grid-cols-2">
                @foreach ([
                    'id-photo' => __('ID picture (head and chest)'),
                    'full-body-photo' => __('Full body picture'),
                    'action-photo' => __('Action pose picture'),
                    'action-video' => __('Video in action'),
                ] as $slot => $label)
                    @php($column = Athlete::MEDIA[$slot])
                    @php($isVideo = $slot === 'action-video')
                    <div class="space-y-2" wire:key="media-{{ $slot }}">
                        <flux:input type="file" wire:model="uploads.{{ $column }}" :label="$label" :accept="$isVideo ? 'video/mp4,video/quicktime,video/webm' : 'image/jpeg,image/png,image/webp'" />
                        <flux:text class="text-sm" wire:loading wire:target="uploads.{{ $column }}">{{ __('Uploading, please wait...') }}</flux:text>
                        @if ($uploads[$column])
                            @if (! $isVideo && $uploads[$column]->isPreviewable())
                                <img src="{{ $uploads[$column]->temporaryUrl() }}" alt="{{ $label }}" class="max-h-48 rounded-lg" />
                            @endif
                            <flux:text class="text-sm">{{ __('Ready. Click Save to keep it.') }}</flux:text>
                        @elseif ($url = $athlete?->mediaUrl($slot))
                            @if ($isVideo)
                                <video src="{{ $url }}" controls preload="metadata" class="max-h-48 rounded-lg"></video>
                            @else
                                <img src="{{ $url }}" alt="{{ $label }}" class="max-h-48 rounded-lg" />
                            @endif
                            <flux:button type="button" size="xs" variant="ghost" wire:click="removeMedia('{{ $slot }}')" wire:confirm="{{ __('Remove this file? This cannot be undone.') }}">{{ __('Remove') }}</flux:button>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Payment') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.session_rate" type="number" min="0" step="0.01" :label="__('Rate per session ($)')" :description="__('Applies to new sessions. Past sessions keep their price.')" required />
                <flux:select wire:model="form.status" :label="__('Status')" :description="__('Inactive athletes are kept but not offered on the board.')">
                    <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
                    <flux:select.option value="inactive">{{ __('Inactive') }}</flux:select.option>
                </flux:select>
            </div>
            <flux:checkbox wire:model="form.sms_reminders_opt_in" :label="__('Agreed to receive payment reminders by text')" :description="__('For athletes under 18, texts go to the guardian if one is entered, otherwise the father, then the mother. That person must have agreed.')" />
        </div>

        @if ($errors->any())
            <flux:text class="text-red-600 dark:text-red-400">{{ __('Not saved yet. Please fix the fields marked in red above.') }}</flux:text>
        @endif

        <div class="flex items-center gap-2">
            <flux:button :href="$athlete ? route('athletes.show', $athlete) : route('athletes.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:spacer />
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="uploads, save">{{ __('Save') }}</flux:button>
        </div>
    </form>
</section>
